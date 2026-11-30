import pytest

from evaluation.metrics import (
    Box,
    Detection,
    GroundTruth,
    ImageResult,
    evaluate_detections,
)

CATALOG = ("stupa", "relief")


def box(left: float, top: float, right: float, bottom: float) -> Box:
    return Box(left=left, top=top, right=right, bottom=bottom)


def truth(class_index: int, coordinates: tuple[float, float, float, float]) -> GroundTruth:
    return GroundTruth(class_index=class_index, box=box(*coordinates))


def prediction(
    class_index: int,
    coordinates: tuple[float, float, float, float],
    confidence: float = 0.9,
) -> Detection:
    return Detection(
        class_index=class_index,
        confidence=confidence,
        box=box(*coordinates),
    )


def image(
    ground_truths: tuple[GroundTruth, ...],
    detections: tuple[Detection, ...],
    name: str = "crop",
) -> ImageResult:
    return ImageResult(name=name, detections=detections, ground_truths=ground_truths)


def test_iou_is_one_for_identical_boxes_and_zero_for_disjoint_boxes() -> None:
    first = box(0, 0, 10, 10)

    assert first.iou(box(0, 0, 10, 10)) == pytest.approx(1.0)
    assert first.iou(box(20, 20, 30, 30)) == 0.0


def test_iou_is_the_intersection_over_the_union() -> None:
    assert box(0, 0, 10, 10).iou(box(0, 0, 10, 5)) == pytest.approx(0.5)


def test_a_perfect_prediction_is_a_true_positive() -> None:
    metrics = evaluate_detections(
        [
            image((truth(0, (0, 0, 10, 10)),), (prediction(0, (0, 0, 10, 10)),)),
            image(
                (truth(0, (0, 0, 10, 10)),),
                (prediction(0, (0, 0, 10, 10)),),
                name="second",
            ),
        ],
        CATALOG,
        0.5,
    )

    assert metrics.true_positives == 2
    assert metrics.false_positives == 0
    assert metrics.false_negatives == 0
    assert metrics.macro_f1 == pytest.approx(1.0)
    assert metrics.classes[0].precision == pytest.approx(1.0)
    assert metrics.classes[0].recall == pytest.approx(1.0)
    assert metrics.classes[0].f1 == pytest.approx(1.0)
    assert metrics.confusion[0][0] == 2
    assert metrics.confusion[0][len(CATALOG)] == 0


def test_macro_f1_ignores_classes_absent_from_both_annotations_and_predictions() -> None:
    metrics = evaluate_detections(
        [image((truth(0, (0, 0, 10, 10)),), (prediction(0, (0, 0, 10, 10)),))],
        CATALOG,
        0.5,
    )

    assert metrics.classes[1].support == 0
    assert metrics.classes[1].predicted == 0
    assert metrics.macro_f1 == pytest.approx(1.0)


def test_an_unmatched_prediction_is_a_false_positive_in_the_background_row() -> None:
    metrics = evaluate_detections(
        [
            image(
                (truth(0, (0, 0, 10, 10)),),
                (prediction(0, (20, 20, 30, 30)),),
            )
        ],
        CATALOG,
        0.5,
    )

    background = len(CATALOG)
    assert metrics.classes[0].false_positives == 1
    assert metrics.classes[0].false_negatives == 1
    assert metrics.confusion[background][0] == 1
    assert metrics.confusion[0][background] == 1
    assert metrics.macro_f1 == 0.0


def test_an_annotation_without_a_prediction_is_a_false_negative_in_the_background_column() -> None:
    metrics = evaluate_detections(
        [image((truth(0, (0, 0, 10, 10)),), ())],
        CATALOG,
        0.5,
    )

    assert metrics.classes[0].false_negatives == 1
    assert metrics.confusion[0][len(CATALOG)] == 1
    assert metrics.classes[0].recall == 0.0


def test_a_cross_class_match_is_recorded_as_confusion_not_hidden() -> None:
    metrics = evaluate_detections(
        [
            image(
                (truth(0, (0, 0, 10, 10)),),
                (prediction(1, (0, 0, 10, 10)),),
            )
        ],
        CATALOG,
        0.5,
    )

    assert metrics.confusion[0][1] == 1
    assert metrics.confusion[1][0] == 0
    assert metrics.classes[0].false_negatives == 1
    assert metrics.classes[1].false_positives == 1
    assert metrics.classes[0].f1 == 0.0
    assert metrics.classes[1].f1 == 0.0


def test_only_the_strongest_duplicate_prediction_matches_an_annotation() -> None:
    metrics = evaluate_detections(
        [
            image(
                (truth(0, (0, 0, 10, 10)),),
                (
                    prediction(0, (0, 0, 10, 10), confidence=0.4),
                    prediction(0, (0, 0, 10, 10), confidence=0.9),
                ),
            )
        ],
        CATALOG,
        0.5,
    )

    assert metrics.classes[0].true_positives == 1
    assert metrics.classes[0].false_positives == 1
    assert metrics.classes[0].precision == pytest.approx(0.5)
    assert metrics.classes[0].recall == pytest.approx(1.0)


def test_matching_prefers_the_highest_iou_over_annotation_order() -> None:
    metrics = evaluate_detections(
        [
            image(
                (
                    truth(0, (0, 0, 10, 10)),
                    truth(1, (5, 0, 15, 10)),
                ),
                (prediction(0, (4, 0, 14, 10)),),
            )
        ],
        CATALOG,
        0.5,
    )

    # The prediction overlaps the second annotation more, so the confusion cell is (1, 0).
    assert metrics.confusion[1][0] == 1
    assert metrics.confusion[0][len(CATALOG)] == 1


def test_matching_removes_annotations_by_their_current_position() -> None:
    metrics = evaluate_detections(
        [
            image(
                (
                    truth(0, (0, 0, 10, 10)),
                    truth(0, (20, 0, 30, 10)),
                    truth(0, (40, 0, 50, 10)),
                ),
                (
                    prediction(0, (40, 0, 50, 10), confidence=0.9),
                    prediction(0, (0, 0, 10, 10), confidence=0.8),
                ),
            )
        ],
        CATALOG,
        0.5,
    )

    assert metrics.classes[0].true_positives == 2
    assert metrics.classes[0].false_negatives == 1
    assert metrics.confusion[0][0] == 2


def test_the_iou_threshold_is_inclusive() -> None:
    touching = image(
        (truth(0, (0, 0, 10, 10)),),
        (prediction(0, (0, 0, 10, 5)),),
    )

    assert (
        evaluate_detections([touching], CATALOG, 0.5).classes[0].true_positives
        == 1
    )
    assert (
        evaluate_detections([touching], CATALOG, 0.5001).classes[0].true_positives
        == 0
    )


@pytest.mark.parametrize("class_index", [2, 99])
def test_an_annotation_outside_the_catalog_is_refused(class_index: int) -> None:
    with pytest.raises(ValueError, match="annotation uses class index"):
        evaluate_detections(
            [image((truth(class_index, (0, 0, 10, 10)),), ())],
            CATALOG,
            0.5,
        )


def test_a_prediction_outside_the_catalog_is_refused() -> None:
    with pytest.raises(ValueError, match="prediction uses class index"):
        evaluate_detections(
            [image((), (prediction(5, (0, 0, 10, 10)),))],
            CATALOG,
            0.5,
        )


@pytest.mark.parametrize("threshold", [0.0, -0.1, 1.1, float("nan")])
def test_an_invalid_iou_threshold_is_refused(threshold: float) -> None:
    with pytest.raises(ValueError, match="IoU threshold"):
        evaluate_detections([], CATALOG, threshold)


def test_an_empty_evaluation_reports_zeroes_and_a_full_matrix() -> None:
    metrics = evaluate_detections([], CATALOG, 0.5)

    assert metrics.images == 0
    assert metrics.ground_truths == 0
    assert metrics.predictions == 0
    assert metrics.macro_f1 == 0.0
    assert metrics.confusion == ((0, 0, 0), (0, 0, 0), (0, 0, 0))
    assert metrics.labels == (*CATALOG, "background")
