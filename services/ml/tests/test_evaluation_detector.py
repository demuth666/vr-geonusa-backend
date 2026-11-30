from pathlib import Path
from types import SimpleNamespace
from typing import Any

import pytest

from evaluation.detector import UltralyticsDetector, load_ultralytics_detector
from evaluation.errors import EvaluationError


class FakeYoloModel:
    """A stand-in for an Ultralytics model, shaped like the results it returns."""

    def __init__(
        self,
        boxes: tuple[Any, ...] = (),
        names: dict[int, str] | list[str] | None = None,
    ) -> None:
        self.names = names or {0: "stupa", 1: "relief"}
        self.calls: list[dict[str, Any]] = []
        self._boxes = list(boxes)
        self._results = True

    def without_results(self) -> "FakeYoloModel":
        self._results = False

        return self

    def predict(self, source: Any, **kwargs: Any) -> list[Any]:
        self.calls.append({"source": source, **kwargs})

        return [SimpleNamespace(boxes=self._boxes)] if self._results else []


def box(
    class_index: int, confidence: float, coordinates: tuple[float, float, float, float]
) -> Any:
    return SimpleNamespace(cls=class_index, conf=confidence, xyxy=[list(coordinates)])


def detector_for(
    model: FakeYoloModel,
    image_size: int = 640,
    confidence_threshold: float = 0.25,
    device: str = "cpu",
) -> UltralyticsDetector:
    return UltralyticsDetector(
        model=model,
        image_size=image_size,
        confidence_threshold=confidence_threshold,
        device=device,
    )


def test_the_adapter_reports_the_models_own_label_names() -> None:
    assert dict(detector_for(FakeYoloModel()).class_names) == {
        0: "stupa",
        1: "relief",
    }


def test_the_adapter_accepts_a_names_list() -> None:
    assert dict(detector_for(FakeYoloModel(names=["stupa", "relief"])).class_names) == {
        0: "stupa",
        1: "relief",
    }


def test_the_adapter_converts_model_boxes_into_detections_on_the_image() -> None:
    model = FakeYoloModel([box(1, 0.8123, (12.5, 40.0, 300.25, 480.0))])

    detections = detector_for(model).predict(Path("crop.png"))

    assert len(detections) == 1
    assert detections[0].class_index == 1
    assert detections[0].confidence == pytest.approx(0.8123)
    assert detections[0].box.left == pytest.approx(12.5)
    assert detections[0].box.bottom == pytest.approx(480.0)


def test_the_adapter_runs_at_the_configured_size_confidence_and_device() -> None:
    model = FakeYoloModel()
    image = Path("crop.png")

    detector_for(model, image_size=320, confidence_threshold=0.4, device="cpu").predict(
        image
    )

    assert model.calls == [
        {
            "source": str(image),
            "imgsz": 320,
            "conf": 0.4,
            "device": "cpu",
            "verbose": False,
        }
    ]


def test_the_adapter_reports_no_detections_when_the_model_finds_nothing() -> None:
    assert detector_for(FakeYoloModel()).predict(Path("crop.png")) == []


def test_the_adapter_reports_no_detections_when_the_model_returns_no_results() -> None:
    model = FakeYoloModel().without_results()

    assert detector_for(model).predict(Path("crop.png")) == []


def test_loading_refuses_an_artifact_that_is_not_there(tmp_path: Path) -> None:
    with pytest.raises(EvaluationError, match="not there"):
        load_ultralytics_detector(tmp_path / "missing.pt", 640, 0.25)
