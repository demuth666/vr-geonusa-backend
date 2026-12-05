"""The pinned inputs that define one evaluation run."""

import math
from dataclasses import dataclass
from pathlib import Path

from dataset.split import SPLITS
from evaluation.errors import EvaluationError
from repository import repository_root

DEFAULT_SPLIT = "test"
DEFAULT_CONFIDENCE_THRESHOLD = 0.25
DEFAULT_IOU_THRESHOLD = 0.5
DEFAULT_IMAGE_SIZE = 640
DEFAULT_DEVICE = "cpu"

_INVALID_VERSION_CHARACTERS = frozenset('<>:"/\\|?*')


@dataclass(frozen=True)
class EvaluationConfig:
    """What to evaluate, on which split, and with which matching thresholds."""

    dataset: Path
    artifact: Path
    model_version: str
    split: str = DEFAULT_SPLIT
    confidence_threshold: float = DEFAULT_CONFIDENCE_THRESHOLD
    iou_threshold: float = DEFAULT_IOU_THRESHOLD
    image_size: int = DEFAULT_IMAGE_SIZE
    device: str = DEFAULT_DEVICE

    def __post_init__(self) -> None:
        object.__setattr__(self, "dataset", Path(self.dataset))
        object.__setattr__(self, "artifact", Path(self.artifact))
        _validate_model_version(self.model_version)

        if self.split not in SPLITS:
            raise EvaluationError(
                f"the evaluation split must be one of {', '.join(SPLITS)}, got {self.split!r}"
            )

        _probability("confidence threshold", self.confidence_threshold)
        _iou_threshold(self.iou_threshold)
        _positive_int("image size", self.image_size)

        if not isinstance(self.device, str) or not self.device.strip():
            raise EvaluationError("the inference device must be a non-empty string")
        object.__setattr__(self, "device", self.device.strip())


def default_report_path(model_version: str, split: str) -> Path:
    """Where an evaluation report lands when the caller does not choose a path."""
    _validate_model_version(model_version)
    if split not in SPLITS:
        raise EvaluationError(f"unknown evaluation split {split!r}")

    return repository_root() / "reports" / model_version / f"evaluation-{split}.json"


def _validate_model_version(model_version: str) -> None:
    """The version names the report directory, so it must be one directory name."""
    if not isinstance(model_version, str):
        raise EvaluationError(
            f"the model version must be a string, got {type(model_version).__name__}"
        )

    candidate = Path(model_version)
    if (
        not model_version
        or model_version != model_version.strip()
        or model_version.startswith(".")
        or _INVALID_VERSION_CHARACTERS & set(model_version)
        or candidate.is_absolute()
        or candidate.name != model_version
    ):
        raise EvaluationError(
            "the model version must be an explicit single directory name such as "
            f"'geometry-yolo11s-v1', got {model_version!r}"
        )


def _probability(name: str, value: float) -> None:
    if (
        not isinstance(value, (int, float))
        or isinstance(value, bool)
        or not math.isfinite(value)
        or not 0.0 <= value <= 1.0
    ):
        raise EvaluationError(f"the {name} must be between 0 and 1, got {value!r}")


def _iou_threshold(value: float) -> None:
    if (
        not isinstance(value, (int, float))
        or isinstance(value, bool)
        or not math.isfinite(value)
        or not 0.0 < value <= 1.0
    ):
        raise EvaluationError(
            f"the matching IoU threshold must be greater than 0 and at most 1, got {value!r}"
        )


def _positive_int(name: str, value: int) -> None:
    if not isinstance(value, int) or isinstance(value, bool) or value <= 0:
        raise EvaluationError(f"the {name} must be a positive integer, got {value!r}")
