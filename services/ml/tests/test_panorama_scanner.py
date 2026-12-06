import json
from pathlib import Path
from typing import Any

from PIL import Image

from app.scan_panoramas import build_scan_views, scan_manifest
from preprocessing.panorama import (
    angular_distance_deg,
    project_equirectangular_view,
    scan_equirectangular_panorama,
    view_box_to_yaw_pitch,
)


class FakePredictor:
    def __init__(self, responses_by_call: list[dict[str, Any]]) -> None:
        self._responses = responses_by_call
        self._index = 0

    def predict(self, image: bytes) -> dict[str, Any]:
        assert len(image) > 0
        response = self._responses[self._index % len(self._responses)]
        self._index += 1
        return response


def test_equirectangular_projection_matches_aframe_sky_coordinates() -> None:
    eq_w, eq_h = 360, 180
    panorama = Image.new("RGB", (eq_w, eq_h), (0, 0, 0))
    pixels = panorama.load()
    assert pixels is not None

    # Paint a bright target at world (yaw=42, pitch=-15) using A-Frame <a-sky> mapping.
    target_yaw, target_pitch = 42.0, -15.0
    u = ((target_yaw + 270.0) % 360.0) / 360.0
    v = (90.0 - target_pitch) / 180.0
    cx = round(u * (eq_w - 1))
    cy = round(v * (eq_h - 1))
    for dy in range(-2, 3):
        for dx in range(-2, 3):
            pixels[(cx + dx) % eq_w, min(max(cy + dy, 0), eq_h - 1)] = (255, 255, 255)

    crop_size = 160
    crop = project_equirectangular_view(
        panorama,
        yaw_deg=30.0,
        pitch_deg=-10.0,
        fov_deg=90.0,
        size=crop_size,
    )
    crop_px = crop.load()
    assert crop_px is not None

    bright_points = [
        (x, y)
        for y in range(crop_size)
        for x in range(crop_size)
        if crop_px[x, y][0] > 200
    ]
    assert bright_points, "Expected painted marker inside the projected perspective crop"

    avg_x = sum(x for x, _ in bright_points) / len(bright_points)
    avg_y = sum(y for _, y in bright_points) / len(bright_points)
    recovered_yaw, recovered_pitch = view_box_to_yaw_pitch(
        [avg_x - 2, avg_y - 2, avg_x + 2, avg_y + 2],
        yaw_deg=30.0,
        pitch_deg=-10.0,
        fov_deg=90.0,
        size=crop_size,
    )

    assert angular_distance_deg(target_yaw, target_pitch, recovered_yaw, recovered_pitch) < 2.5


def test_scan_deduplicates_overlapping_detections_and_filters_low_confidence() -> None:
    panorama = Image.new("RGB", (200, 100), (20, 40, 60))
    predictor = FakePredictor(
        [
            {
                "model_version": "geometry-yolo11s-v1",
                "detections": [
                    {"class": "kubus", "confidence": 0.62, "bounding_box": [290, 290, 350, 350]},
                    {"class": "balok", "confidence": 0.20, "bounding_box": [100, 100, 200, 200]},
                ],
            },
            {
                "model_version": "geometry-yolo11s-v1",
                "detections": [
                    # Same spot (yaw=0, pitch=0) seen from yaw=10 view -> center shifted left,
                    # should still deduplicate with stronger 0.85 confidence and keep distinct class.
                    {"class": "kubus", "confidence": 0.85, "bounding_box": [200, 290, 260, 350]},
                    {"class": "tabung", "confidence": 0.71, "bounding_box": [200, 290, 260, 350]},
                ],
            },
        ]
    )

    version, hints = scan_equirectangular_panorama(
        panorama,
        predictor,
        views=[(0.0, 0.0), (10.0, 0.0)],
        fov_deg=90.0,
        view_size=640,
        min_confidence=0.35,
        dedupe_angle_deg=20.0,
    )

    assert version == "geometry-yolo11s-v1"
    assert [(h.class_key, h.confidence) for h in hints] == [
        ("kubus", 0.85),
        ("tabung", 0.71),
    ]
    assert hints[0].width_deg > 1.0
    assert hints[0].height_deg > 1.0


def test_scan_manifest_supports_limit_and_resume(tmp_path: Path) -> None:
    p1 = tmp_path / "p1.jpg"
    p2 = tmp_path / "p2.jpg"
    Image.new("RGB", (120, 60), (10, 10, 10)).save(p1)
    Image.new("RGB", (120, 60), (20, 20, 20)).save(p2)

    output = tmp_path / "hints.json"
    nodes = [
        {"panorama_node_id": 1, "url": str(p1)},
        {"panorama_node_id": 2, "url": str(p2)},
    ]

    predictor = FakePredictor(
        [
            {
                "model_version": "dummy-v1",
                "detections": [
                    {"class": "kubus", "confidence": 0.9, "bounding_box": [280, 280, 360, 360]},
                ],
            }
        ]
    )

    first = scan_manifest(
        nodes,
        predictor,
        output_path=output,
        views=build_scan_views(horizontal_steps=1),
        view_size=64,
        limit=1,
    )
    assert first["scanned_node_ids"] == [1]
    assert len(first["hints"]) == 1

    second = scan_manifest(
        nodes,
        predictor,
        output_path=output,
        views=build_scan_views(horizontal_steps=1),
        view_size=64,
        resume=True,
    )
    assert second["scanned_node_ids"] == [1, 2]
    assert len(second["hints"]) == 2
    assert json.loads(output.read_text(encoding="utf-8"))["scanned_node_ids"] == [1, 2]


def test_scan_manifest_preserves_portable_panorama_url_and_resumes_across_ids(tmp_path: Path) -> None:
    p1 = tmp_path / "p1.jpg"
    p2 = tmp_path / "p2.jpg"
    Image.new("RGB", (120, 60), (10, 10, 10)).save(p1)
    Image.new("RGB", (120, 60), (20, 20, 20)).save(p2)

    output = tmp_path / "portable-hints.json"
    predictor = FakePredictor(
        [
            {
                "model_version": "geometry-yolo11s-v2",
                "detections": [
                    {"class": "kubus", "confidence": 0.9, "bounding_box": [280, 280, 360, 360]},
                ],
            }
        ]
    )

    first = scan_manifest(
        [
            {"panorama_node_id": 294, "panorama_url": "panoramas/borobudur/a.jpg", "url": str(p1)},
            {"panorama_node_id": 295, "panorama_url": "panoramas/borobudur/b.jpg", "url": str(p2)},
        ],
        predictor,
        output_path=output,
        views=build_scan_views(horizontal_steps=1),
        view_size=64,
        limit=1,
    )

    assert first["scanned_panorama_urls"] == ["panoramas/borobudur/a.jpg"]
    assert first["hints"][0]["panorama_url"] == "panoramas/borobudur/a.jpg"

    second = scan_manifest(
        [
            {"panorama_node_id": 4, "panorama_url": "panoramas/borobudur/a.jpg", "url": str(p1)},
            {"panorama_node_id": 5, "panorama_url": "panoramas/borobudur/b.jpg", "url": str(p2)},
        ],
        predictor,
        output_path=output,
        views=build_scan_views(horizontal_steps=1),
        view_size=64,
        resume=True,
    )

    assert second["scanned_panorama_urls"] == [
        "panoramas/borobudur/a.jpg",
        "panoramas/borobudur/b.jpg",
    ]
    assert [h["panorama_url"] for h in second["hints"]] == [
        "panoramas/borobudur/a.jpg",
        "panoramas/borobudur/b.jpg",
    ]
