"""The detector adapter evaluation runs behind.

Importing this module never imports Ultralytics: its runtime is an opt-in install, and the
metric tests use a substituted detector instead. The adapter is deliberately separate from
the FastAPI service, so evaluation never starts or depends on the runtime API.
"""

from collections.abc import Iterable, Mapping, Sequence
from pathlib import Path
from typing import Any, Protocol

from evaluation.errors import EvaluationError
from evaluation.metrics import Box, Detection


class Detector(Protocol):
    """A loaded model, able to name its classes and predict boxes for one image file."""

    @property
    def class_names(self) -> Mapping[int, str]: ...

    def predict(self, image: Path) -> Sequence[Detection]: ...


class YoloModel(Protocol):
    """The slice of the Ultralytics model API this adapter uses."""

    @property
    def names(self) -> Mapping[int, str] | Sequence[str]: ...

    def predict(self, source: Any, **kwargs: Any) -> Iterable[Any]: ...


class UltralyticsDetector:
    """Runs an already-loaded YOLO model over image files, in the image's own pixels."""

    def __init__(
        self,
        model: YoloModel,
        image_size: int,
        confidence_threshold: float,
        device: str = "cpu",
    ) -> None:
        self._model = model
        self._image_size = image_size
        self._confidence_threshold = confidence_threshold
        self._device = device

    @property
    def class_names(self) -> Mapping[int, str]:
        names = self._model.names
        if isinstance(names, Mapping):
            return dict(names)

        return {index: name for index, name in enumerate(names)}

    def predict(self, image: Path) -> Sequence[Detection]:
        results = list(
            self._model.predict(
                source=str(image),
                imgsz=self._image_size,
                conf=self._confidence_threshold,
                device=self._device,
                verbose=False,
            )
        )

        if not results or results[0].boxes is None:
            return []

        return [
            Detection(
                class_index=int(box.cls),
                confidence=float(box.conf),
                box=_xyxy(box),
            )
            for box in results[0].boxes
        ]


def load_ultralytics_detector(
    artifact: Path,
    image_size: int,
    confidence_threshold: float,
    device: str = "cpu",
) -> UltralyticsDetector:
    """Loads the configured artifact. Called once, before the first image is evaluated."""
    artifact = Path(artifact)
    # Ultralytics downloads a checkpoint that is not on disk; an artifact the caller never
    # provided must fail here instead of reaching for the network mid-evaluation.
    if not artifact.is_file():
        raise EvaluationError(f"the model artifact is not there: {artifact}")

    try:
        from ultralytics import YOLO
    except ImportError as error:
        raise EvaluationError(
            "the ultralytics runtime is not installed; install requirements-yolo.txt "
            "to evaluate a detector"
        ) from error

    try:
        model = YOLO(str(artifact))
    except Exception as error:
        raise EvaluationError(
            f"the model artifact '{artifact}' could not be loaded: {error}"
        ) from error

    return UltralyticsDetector(
        model=model,
        image_size=image_size,
        confidence_threshold=confidence_threshold,
        device=device,
    )


def _xyxy(box: Any) -> Box:
    left, top, right, bottom = (float(value) for value in box.xyxy[0])

    return Box(left=left, top=top, right=right, bottom=bottom)
