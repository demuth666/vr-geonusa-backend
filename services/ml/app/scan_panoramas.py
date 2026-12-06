"""Offline panorama scanner that projects 360° panoramas and extracts (yaw, pitch) geometry hints."""

import argparse
from collections.abc import Sequence
from io import BytesIO
import json
from pathlib import Path
from typing import Any
import urllib.request
from uuid import uuid4

from PIL import Image

from app.config import Settings
from app.detector import build_detector
from app.yolo_backend import load_yolo_backend
from preprocessing.panorama import PanoramaPredictor, scan_equirectangular_panorama


class HttpPredictor:
    """Calls an already-running ML service `/v1/predict` endpoint to avoid loading a second model."""

    def __init__(self, predict_url: str, timeout: float = 60.0) -> None:
        self._predict_url = predict_url
        self._timeout = timeout

    def predict(self, image: bytes) -> dict[str, Any]:
        boundary = uuid4().hex
        parts: list[bytes] = []
        for name, val in (
            ("panorama_node_id", "1"),
            ("camera_yaw", "0"),
            ("camera_pitch", "0"),
            ("camera_fov", "90"),
        ):
            parts.append(
                f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"\r\n\r\n{val}\r\n'.encode()
            )
        parts.append(
            f'--{boundary}\r\nContent-Disposition: form-data; name="image"; filename="view.jpg"\r\n'
            f"Content-Type: image/jpeg\r\n\r\n".encode()
            + image
            + b"\r\n"
        )
        parts.append(f"--{boundary}--\r\n".encode())
        request = urllib.request.Request(
            self._predict_url,
            data=b"".join(parts),
            headers={"Content-Type": f"multipart/form-data; boundary={boundary}"},
            method="POST",
        )
        with urllib.request.urlopen(request, timeout=self._timeout) as response:
            return json.loads(response.read().decode("utf-8"))


def load_image_from_source(source: str) -> Image.Image:
    if source.startswith(("http://", "https://")):
        with urllib.request.urlopen(source, timeout=30) as response:
            payload = response.read()
        return Image.open(BytesIO(payload))

    return Image.open(Path(source))


def build_scan_views(horizontal_steps: int = 6, pitches: Sequence[float] = (0.0,)) -> list[tuple[float, float]]:
    step = 360.0 / horizontal_steps
    views: list[tuple[float, float]] = []
    for pitch in pitches:
        for index in range(horizontal_steps):
            raw_yaw = index * step
            yaw = ((raw_yaw + 180.0) % 360.0) - 180.0
            views.append((yaw, float(pitch)))
    return views


def scan_manifest(
    manifest_nodes: Sequence[dict[str, Any]],
    predictor: PanoramaPredictor,
    *,
    output_path: Path,
    min_confidence: float = 0.35,
    fov_deg: float = 90.0,
    view_size: int = 640,
    dedupe_angle_deg: float = 20.0,
    views: Sequence[tuple[float, float]] | None = None,
    resume: bool = False,
    limit: int | None = None,
) -> dict[str, Any]:
    scan_views = list(views) if views is not None else build_scan_views()
    existing_hints: list[dict[str, Any]] = []
    scanned_ids: set[int] = set()
    scanned_urls: set[str] = set()
    model_version: str | None = None

    if resume and output_path.is_file():
        saved = json.loads(output_path.read_text(encoding="utf-8"))
        model_version = saved.get("model_version")
        existing_hints = list(saved.get("hints", []))
        scanned_ids = {int(item) for item in saved.get("scanned_node_ids", [])}
        scanned_urls = {str(item) for item in saved.get("scanned_panorama_urls", []) if item}

    hints = list(existing_hints)
    processed_this_run = 0

    def build_payload() -> dict[str, Any]:
        payload: dict[str, Any] = {
            "model_version": model_version,
            "scanned_node_ids": sorted(scanned_ids),
            "hints": hints,
        }
        if scanned_urls:
            payload["scanned_panorama_urls"] = sorted(scanned_urls)
        return payload

    for entry in manifest_nodes:
        if limit is not None and processed_this_run >= limit:
            break

        node_id = int(entry["panorama_node_id"])
        raw_url = entry.get("panorama_url")
        panorama_url = str(raw_url).strip() if isinstance(raw_url, str) and raw_url.strip() else None

        already_scanned = (
            panorama_url in scanned_urls
            if panorama_url is not None and scanned_urls
            else node_id in scanned_ids
        )
        if already_scanned:
            continue

        source = str(entry["url"])
        with load_image_from_source(source) as panorama:
            detected_version, node_hints = scan_equirectangular_panorama(
                panorama,
                predictor,
                views=scan_views,
                fov_deg=fov_deg,
                view_size=view_size,
                min_confidence=min_confidence,
                dedupe_angle_deg=dedupe_angle_deg,
            )

        if detected_version:
            model_version = detected_version

        for hint in node_hints:
            hint_payload: dict[str, Any] = {
                "panorama_node_id": node_id,
                "class_key": hint.class_key,
                "confidence": hint.confidence,
                "yaw": hint.yaw,
                "pitch": hint.pitch,
                "width_deg": hint.width_deg,
                "height_deg": hint.height_deg,
            }
            if panorama_url is not None:
                hint_payload["panorama_url"] = panorama_url
            hints.append(hint_payload)

        scanned_ids.add(node_id)
        if panorama_url is not None:
            scanned_urls.add(panorama_url)
        processed_this_run += 1

        # Persist incrementally so long 800-node runs can resume cleanly if interrupted.
        output_path.parent.mkdir(parents=True, exist_ok=True)
        output_path.write_text(json.dumps(build_payload(), indent=2), encoding="utf-8")

    result = build_payload()
    output_path.parent.mkdir(parents=True, exist_ok=True)
    output_path.write_text(json.dumps(result, indent=2), encoding="utf-8")
    return result


def parse_args(argv: Sequence[str] | None = None) -> argparse.Namespace:
    parser = argparse.ArgumentParser(description="Pre-detect geometry shapes across 360° panoramas.")
    parser.add_argument("--manifest", required=True, type=Path, help="Input JSON manifest from Laravel.")
    parser.add_argument("--output", required=True, type=Path, help="Output JSON hints file.")
    parser.add_argument("--min-confidence", type=float, default=0.35)
    parser.add_argument("--fov", type=float, default=90.0)
    parser.add_argument("--view-size", type=int, default=640)
    parser.add_argument("--dedupe-angle", type=float, default=20.0)
    parser.add_argument("--horizontal-steps", type=int, default=6)
    parser.add_argument("--pitches", type=str, default="0", help="Comma-separated camera pitches in degrees.")
    parser.add_argument("--limit", type=int, default=None)
    parser.add_argument("--resume", action="store_true")
    parser.add_argument(
        "--ml-url",
        type=str,
        default=None,
        help="Optional running ML service predict URL (e.g. http://127.0.0.1:8001/v1/predict).",
    )
    return parser.parse_args(argv)


def main(argv: Sequence[str] | None = None) -> int:
    args = parse_args(argv)
    if args.ml_url:
        predictor: PanoramaPredictor = HttpPredictor(args.ml_url)
    else:
        detector = build_detector(Settings.from_environment(), load_backend=load_yolo_backend)

        if not detector.status.ready:
            raise RuntimeError(f"Detector is not ready: {detector.status.reason}")

        predictor = detector

    manifest = json.loads(args.manifest.read_text(encoding="utf-8"))
    nodes = manifest.get("nodes", [])
    pitches = [float(part.strip()) for part in args.pitches.split(",") if part.strip()]
    views = build_scan_views(horizontal_steps=args.horizontal_steps, pitches=pitches)

    result = scan_manifest(
        nodes,
        predictor,
        output_path=args.output,
        min_confidence=args.min_confidence,
        fov_deg=args.fov,
        view_size=args.view_size,
        dedupe_angle_deg=args.dedupe_angle,
        views=views,
        resume=args.resume,
        limit=args.limit,
    )
    print(
        f"Scanned {len(result['scanned_node_ids'])} node(s); "
        f"saved {len(result['hints'])} hint(s) for model {result['model_version']} -> {args.output}"
    )
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
