"""IoU matching and per-class detection metrics.

Matching is class-agnostic: predictions are processed strongest first, and each one is
matched to the unmatched ground truth with the highest IoU at or above the threshold. A
same-class match is a true positive; a cross-class match is one false positive for the
predicted class and one false negative for the ground-truth class. The confusion matrix
therefore shows misclassification instead of hiding it as background.

The module is deliberately free of Ultralytics, FastAPI, and NumPy so the metric rules can
be tested without a model artifact or an inference runtime.
"""

import math
from collections.abc import Sequence
from dataclasses import dataclass


@dataclass(frozen=True)
class Box:
    """A box in pixels, in the coordinates of the image the model was given."""

    left: float
    top: float
    right: float
    bottom: float

    def __post_init__(self) -> None:
        for name in ("left", "top", "right", "bottom"):
            value = getattr(self, name)
            if not math.isfinite(value):
                raise ValueError(f"box {name} must be a finite number, got {value!r}")

        if self.right < self.left:
            raise ValueError(f"box right {self.right} is left of left {self.left}")
        if self.bottom < self.top:
            raise ValueError(f"box bottom {self.bottom} is above top {self.top}")

    @property
    def area(self) -> float:
        return (self.right - self.left) * (self.bottom - self.top)

    def iou(self, other: "Box") -> float:
        """Intersection over union, or 0 for boxes that do not overlap."""
        intersection_width = min(self.right, other.right) - max(self.left, other.left)
        intersection_height = min(self.bottom, other.bottom) - max(self.top, other.top)

        if intersection_width <= 0.0 or intersection_height <= 0.0:
            return 0.0

        intersection = intersection_width * intersection_height
        union = self.area + other.area - intersection

        return intersection / union if union > 0.0 else 0.0


@dataclass(frozen=True)
class Detection:
    """One predicted box, in the coordinates of its image."""

    class_index: int
    confidence: float
    box: Box

    def __post_init__(self) -> None:
        if isinstance(self.class_index, bool) or self.class_index < 0:
            raise ValueError(
                f"detection class index must be non-negative, got {self.class_index!r}"
            )
        if not math.isfinite(self.confidence) or not 0.0 <= self.confidence <= 1.0:
            raise ValueError(
                f"detection confidence must be between 0 and 1, got {self.confidence!r}"
            )


@dataclass(frozen=True)
class GroundTruth:
    """One annotated object, in the coordinates of its image."""

    class_index: int
    box: Box

    def __post_init__(self) -> None:
        if isinstance(self.class_index, bool) or self.class_index < 0:
            raise ValueError(
                f"ground-truth class index must be non-negative, got {self.class_index!r}"
            )


@dataclass(frozen=True)
class ImageResult:
    """One evaluated image: what the model predicted and what was annotated."""

    name: str
    detections: Sequence[Detection]
    ground_truths: Sequence[GroundTruth]


@dataclass(frozen=True)
class ClassMetrics:
    """Precision, recall, and F1 for one class, with the counts they come from."""

    class_index: int
    class_key: str
    support: int
    predicted: int
    true_positives: int
    false_positives: int
    false_negatives: int
    precision: float
    recall: float
    f1: float


@dataclass(frozen=True)
class EvaluationMetrics:
    """The full detection result: per-class metrics and the confusion matrix.

    The matrix has one row and column per class plus a final `background` row/column.
    A cell at `[ground_truth][prediction]` is a match, `[ground_truth][background]` is a
    missed annotation, and `[background][prediction]` is a false positive.
    """

    classes: tuple[ClassMetrics, ...]
    macro_f1: float
    confusion: tuple[tuple[int, ...], ...]
    labels: tuple[str, ...]
    images: int
    ground_truths: int
    predictions: int
    true_positives: int
    false_positives: int
    false_negatives: int

    @property
    def background_index(self) -> int:
        return len(self.labels) - 1


BACKGROUND = "background"


def evaluate_detections(
    images: Sequence[ImageResult],
    class_catalog: Sequence[str],
    iou_threshold: float,
) -> EvaluationMetrics:
    """Matches every prediction once and derives per-class metrics from the matrix."""
    catalog = tuple(class_catalog)
    _validate_inputs(catalog, iou_threshold)

    background = len(catalog)
    matrix = [[0 for _ in range(background + 1)] for _ in range(background + 1)]

    for image in images:
        _evaluate_image(image, matrix, catalog, iou_threshold)

    classes = tuple(
        _class_metrics(index, key, matrix) for index, key in enumerate(catalog)
    )
    evaluated = [
        metrics for metrics in classes if metrics.support > 0 or metrics.predicted > 0
    ]
    macro_f1 = (
        sum(metrics.f1 for metrics in evaluated) / len(evaluated) if evaluated else 0.0
    )

    true_positives = sum(metrics.true_positives for metrics in classes)
    false_positives = sum(metrics.false_positives for metrics in classes)
    false_negatives = sum(metrics.false_negatives for metrics in classes)

    return EvaluationMetrics(
        classes=classes,
        macro_f1=macro_f1,
        confusion=tuple(tuple(row) for row in matrix),
        labels=(*catalog, BACKGROUND),
        images=len(images),
        ground_truths=true_positives + false_negatives,
        predictions=true_positives + false_positives,
        true_positives=true_positives,
        false_positives=false_positives,
        false_negatives=false_negatives,
    )


def _validate_inputs(catalog: Sequence[str], iou_threshold: float) -> None:
    if not catalog:
        raise ValueError("a class catalog is required to evaluate detections")
    if len(set(catalog)) != len(catalog):
        raise ValueError("the class catalog repeats a class key")
    if not math.isfinite(iou_threshold) or not 0.0 < iou_threshold <= 1.0:
        raise ValueError(
            "the matching IoU threshold must be greater than 0 and at most 1, "
            f"got {iou_threshold!r}"
        )


def _evaluate_image(
    image: ImageResult,
    matrix: list[list[int]],
    catalog: Sequence[str],
    iou_threshold: float,
) -> None:
    background = len(catalog)
    for ground_truth in image.ground_truths:
        _check_class(
            ground_truth.class_index, catalog, f"image '{image.name}' annotation"
        )
    for detection in image.detections:
        _check_class(detection.class_index, catalog, f"image '{image.name}' prediction")

    unmatched = list(enumerate(image.ground_truths))

    for detection in _strongest_first(image.detections):
        match = _best_match(detection, unmatched, iou_threshold)

        if match is None:
            matrix[background][detection.class_index] += 1
            continue

        unmatched_position, ground_truth = match
        unmatched.pop(unmatched_position)
        matrix[ground_truth.class_index][detection.class_index] += 1

    for _, ground_truth in unmatched:
        matrix[ground_truth.class_index][background] += 1


def _strongest_first(detections: Sequence[Detection]) -> list[Detection]:
    """Confidence order with a stable tie-break, so matching never depends on input order."""
    return sorted(
        detections,
        key=lambda detection: (
            -detection.confidence,
            detection.class_index,
            detection.box.left,
            detection.box.top,
            detection.box.right,
            detection.box.bottom,
        ),
    )


def _best_match(
    detection: Detection,
    unmatched: Sequence[tuple[int, GroundTruth]],
    iou_threshold: float,
) -> tuple[int, GroundTruth] | None:
    candidates = [
        (position, ground_truth, ground_truth.box.iou(detection.box))
        for position, (_, ground_truth) in enumerate(unmatched)
    ]
    candidates = [candidate for candidate in candidates if candidate[2] >= iou_threshold]
    if not candidates:
        return None

    # Highest overlap wins; a tie falls back to the current annotation order, never to
    # chance. The returned position indexes `unmatched` as it is now, so popping it
    # cannot skip or shift an annotation.
    position, ground_truth, _ = max(
        candidates, key=lambda candidate: (candidate[2], -candidate[0])
    )

    return position, ground_truth


def _check_class(class_index: int, catalog: Sequence[str], subject: str) -> None:
    if not 0 <= class_index < len(catalog):
        raise ValueError(
            f"{subject} uses class index {class_index}, but the catalog has "
            f"{len(catalog)} classes"
        )


def _class_metrics(
    class_index: int, class_key: str, matrix: Sequence[Sequence[int]]
) -> ClassMetrics:
    support = sum(matrix[class_index])
    predicted = sum(row[class_index] for row in matrix)
    true_positives = matrix[class_index][class_index]
    false_positives = predicted - true_positives
    false_negatives = support - true_positives

    precision = (
        true_positives / predicted if predicted > 0 else 0.0
    )
    recall = true_positives / support if support > 0 else 0.0
    f1 = (
        2.0 * precision * recall / (precision + recall)
        if precision + recall > 0.0
        else 0.0
    )

    return ClassMetrics(
        class_index=class_index,
        class_key=class_key,
        support=support,
        predicted=predicted,
        true_positives=true_positives,
        false_positives=false_positives,
        false_negatives=false_negatives,
        precision=precision,
        recall=recall,
        f1=f1,
    )
