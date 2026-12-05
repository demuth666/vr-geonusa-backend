from collections.abc import Sequence
from dataclasses import dataclass
from io import BytesIO
import math
from typing import Any, Protocol

from PIL import Image

try:
    import numpy as np
except ImportError:  # pragma: no cover - fallback used only in minimal no-numpy environments
    np = None  # type: ignore[assignment]

DEFAULT_SCAN_VIEWS: tuple[tuple[float, float], ...] = (
    (0.0, 0.0),
    (60.0, 0.0),
    (120.0, 0.0),
    (180.0, 0.0),
    (-120.0, 0.0),
    (-60.0, 0.0),
)


class PanoramaPredictor(Protocol):
    def predict(self, image: bytes) -> dict[str, Any]: ...


@dataclass(frozen=True)
class PanoramaHintDetection:
    class_key: str
    confidence: float
    yaw: float
    pitch: float
    width_deg: float = 12.0
    height_deg: float = 12.0


def wrap_yaw_deg(yaw_deg: float) -> float:
    """Normalizes an azimuth angle into [-180, 180)."""
    return ((yaw_deg + 180.0) % 360.0) - 180.0


def clamp_pitch_deg(pitch_deg: float) -> float:
    """Clamps an elevation angle into [-90, 90]."""
    return min(max(pitch_deg, -90.0), 90.0)


def angular_distance_deg(yaw1: float, pitch1: float, yaw2: float, pitch2: float) -> float:
    """Great-circle angular distance in degrees between two spherical directions."""
    fx1, fy1, fz1 = _direction_vector(yaw1, pitch1)
    fx2, fy2, fz2 = _direction_vector(yaw2, pitch2)
    dot = min(max(fx1 * fx2 + fy1 * fy2 + fz1 * fz2, -1.0), 1.0)
    return math.degrees(math.acos(dot))


def project_equirectangular_view(
    panorama: Image.Image,
    yaw_deg: float,
    pitch_deg: float,
    fov_deg: float = 90.0,
    size: int = 640,
) -> Image.Image:
    """Projects a perspective crop from an equirectangular image using A-Frame <a-sky> convention.

    Matches A-Frame's `<a-sky>` sphere (`phiStart=0`, `scale=-1 1 1`) and `hotspotPosition`:
    `yaw=0, pitch=0` looks along `-Z` (`u = 0.75`), `yaw=+90` looks along `+X` (`u = 0.0`),
    and `pitch=+90` looks up along `+Y` (`v = 0.0`).
    """
    rgb = panorama.convert("RGB")
    eq_w, eq_h = rgb.size
    focal = (size / 2.0) / math.tan(math.radians(fov_deg) / 2.0)
    center = (size - 1) / 2.0

    forward, right, up = _camera_basis(yaw_deg, pitch_deg)

    if np is not None:
        return _project_numpy(rgb, eq_w, eq_h, focal, center, size, forward, right, up)

    return _project_python(rgb, eq_w, eq_h, focal, center, size, forward, right, up)


def view_box_to_yaw_pitch(
    box: Sequence[float],
    yaw_deg: float,
    pitch_deg: float,
    fov_deg: float = 90.0,
    size: int = 640,
) -> tuple[float, float]:
    """Maps a perspective crop bounding box center `[x1, y1, x2, y2]` back to `(yaw, pitch)`."""
    cx_box = (float(box[0]) + float(box[2])) / 2.0
    cy_box = (float(box[1]) + float(box[3])) / 2.0

    focal = (size / 2.0) / math.tan(math.radians(fov_deg) / 2.0)
    center = (size - 1) / 2.0
    sx = (cx_box - center) / focal
    sy = (center - cy_box) / focal

    forward, right, up = _camera_basis(yaw_deg, pitch_deg)
    dx = forward[0] + sx * right[0] + sy * up[0]
    dy = forward[1] + sx * right[1] + sy * up[1]
    dz = forward[2] + sx * right[2] + sy * up[2]
    norm = math.sqrt(dx * dx + dy * dy + dz * dz) or 1.0

    yaw = math.degrees(math.atan2(dx / norm, -dz / norm))
    pitch = math.degrees(math.asin(min(max(dy / norm, -1.0), 1.0)))

    return round(wrap_yaw_deg(yaw), 3), round(clamp_pitch_deg(pitch), 3)


def view_box_to_spherical_box(
    box: Sequence[float],
    yaw_deg: float,
    pitch_deg: float,
    fov_deg: float = 90.0,
    size: int = 640,
) -> tuple[float, float, float, float]:
    """Maps a perspective crop `[x1, y1, x2, y2]` to `(yaw, pitch, width_deg, height_deg)`."""
    x1, y1, x2, y2 = (float(v) for v in box)
    cx_box = (x1 + x2) / 2.0
    cy_box = (y1 + y2) / 2.0

    yaw, pitch = view_box_to_yaw_pitch(box, yaw_deg, pitch_deg, fov_deg=fov_deg, size=size)
    left_yaw, left_pitch = view_box_to_yaw_pitch([x1, cy_box, x1, cy_box], yaw_deg, pitch_deg, fov_deg=fov_deg, size=size)
    right_yaw, right_pitch = view_box_to_yaw_pitch([x2, cy_box, x2, cy_box], yaw_deg, pitch_deg, fov_deg=fov_deg, size=size)
    top_yaw, top_pitch = view_box_to_yaw_pitch([cx_box, y1, cx_box, y1], yaw_deg, pitch_deg, fov_deg=fov_deg, size=size)
    bottom_yaw, bottom_pitch = view_box_to_yaw_pitch([cx_box, y2, cx_box, y2], yaw_deg, pitch_deg, fov_deg=fov_deg, size=size)

    width_deg = round(max(1.0, angular_distance_deg(left_yaw, left_pitch, right_yaw, right_pitch)), 3)
    height_deg = round(max(1.0, angular_distance_deg(top_yaw, top_pitch, bottom_yaw, bottom_pitch)), 3)

    return yaw, pitch, width_deg, height_deg


def scan_equirectangular_panorama(
    panorama: Image.Image,
    predictor: PanoramaPredictor,
    views: Sequence[tuple[float, float]] = DEFAULT_SCAN_VIEWS,
    fov_deg: float = 90.0,
    view_size: int = 640,
    min_confidence: float = 0.35,
    dedupe_angle_deg: float = 20.0,
) -> tuple[str | None, list[PanoramaHintDetection]]:
    """Projects perspective views, runs predictions, and deduplicates overlapping class hits."""
    raw_hits: list[PanoramaHintDetection] = []
    model_version: str | None = None

    for view_yaw, view_pitch in views:
        crop = project_equirectangular_view(
            panorama,
            yaw_deg=view_yaw,
            pitch_deg=view_pitch,
            fov_deg=fov_deg,
            size=view_size,
        )
        payload = _encode_jpeg(crop)
        response = predictor.predict(payload)
        model_version = response.get("model_version") or model_version

        for detection in response.get("detections", []):
            confidence = float(detection["confidence"])
            if confidence < min_confidence:
                continue

            yaw, pitch, width_deg, height_deg = view_box_to_spherical_box(
                detection["bounding_box"],
                yaw_deg=view_yaw,
                pitch_deg=view_pitch,
                fov_deg=fov_deg,
                size=view_size,
            )
            raw_hits.append(
                PanoramaHintDetection(
                    class_key=str(detection["class"]),
                    confidence=round(confidence, 4),
                    yaw=yaw,
                    pitch=pitch,
                    width_deg=width_deg,
                    height_deg=height_deg,
                )
            )

    return model_version, _deduplicate_hits(raw_hits, dedupe_angle_deg)


def _deduplicate_hits(
    hits: Sequence[PanoramaHintDetection],
    dedupe_angle_deg: float,
) -> list[PanoramaHintDetection]:
    kept: list[PanoramaHintDetection] = []
    for candidate in sorted(hits, key=lambda item: item.confidence, reverse=True):
        if any(
            existing.class_key == candidate.class_key
            and angular_distance_deg(existing.yaw, existing.pitch, candidate.yaw, candidate.pitch)
            <= dedupe_angle_deg
            for existing in kept
        ):
            continue
        kept.append(candidate)
    return kept


def _encode_jpeg(image: Image.Image) -> bytes:
    buffer = BytesIO()
    image.save(buffer, format="JPEG", quality=90)
    return buffer.getvalue()


def _direction_vector(yaw_deg: float, pitch_deg: float) -> tuple[float, float, float]:
    yaw = math.radians(yaw_deg)
    pitch = math.radians(pitch_deg)
    return (
        math.sin(yaw) * math.cos(pitch),
        math.sin(pitch),
        -math.cos(yaw) * math.cos(pitch),
    )


def _camera_basis(
    yaw_deg: float,
    pitch_deg: float,
) -> tuple[tuple[float, float, float], tuple[float, float, float], tuple[float, float, float]]:
    yaw = math.radians(yaw_deg)
    pitch = math.radians(pitch_deg)
    forward = _direction_vector(yaw_deg, pitch_deg)
    right = (math.cos(yaw), 0.0, math.sin(yaw))
    up = (
        -math.sin(yaw) * math.sin(pitch),
        math.cos(pitch),
        math.cos(yaw) * math.sin(pitch),
    )
    return forward, right, up


def _project_numpy(
    rgb: Image.Image,
    eq_w: int,
    eq_h: int,
    focal: float,
    center: float,
    size: int,
    forward: tuple[float, float, float],
    right: tuple[float, float, float],
    up: tuple[float, float, float],
) -> Image.Image:
    src = np.asarray(rgb, dtype=np.uint8)
    grid_y, grid_x = np.mgrid[0:size, 0:size]
    sx = (grid_x - center) / focal
    sy = (center - grid_y) / focal

    dx = forward[0] + sx * right[0] + sy * up[0]
    dy = forward[1] + sx * right[1] + sy * up[1]
    dz = forward[2] + sx * right[2] + sy * up[2]
    norm = np.sqrt(dx * dx + dy * dy + dz * dz)

    yaw = np.degrees(np.arctan2(dx / norm, -dz / norm))
    pitch = np.degrees(np.arcsin(np.clip(dy / norm, -1.0, 1.0)))

    u = ((yaw + 270.0) % 360.0) / 360.0
    v = (90.0 - pitch) / 180.0

    px = np.clip(np.rint(u * (eq_w - 1)), 0, eq_w - 1).astype(np.int32)
    py = np.clip(np.rint(v * (eq_h - 1)), 0, eq_h - 1).astype(np.int32)

    return Image.fromarray(src[py, px], mode="RGB")


def _project_python(
    rgb: Image.Image,
    eq_w: int,
    eq_h: int,
    focal: float,
    center: float,
    size: int,
    forward: tuple[float, float, float],
    right: tuple[float, float, float],
    up: tuple[float, float, float],
) -> Image.Image:
    out = Image.new("RGB", (size, size))
    out_px = out.load()
    src_px = rgb.load()
    assert out_px is not None and src_px is not None

    for py in range(size):
        sy = (center - py) / focal
        for px in range(size):
            sx = (px - center) / focal
            dx = forward[0] + sx * right[0] + sy * up[0]
            dy = forward[1] + sx * right[1] + sy * up[1]
            dz = forward[2] + sx * right[2] + sy * up[2]
            norm = math.sqrt(dx * dx + dy * dy + dz * dz) or 1.0

            yaw = math.degrees(math.atan2(dx / norm, -dz / norm))
            pitch = math.degrees(math.asin(min(max(dy / norm, -1.0), 1.0)))

            u = ((yaw + 270.0) % 360.0) / 360.0
            v = (90.0 - pitch) / 180.0

            eq_x = min(max(round(u * (eq_w - 1)), 0), eq_w - 1)
            eq_y = min(max(round(v * (eq_h - 1)), 0), eq_h - 1)
            out_px[px, py] = src_px[eq_x, eq_y]

    return out
