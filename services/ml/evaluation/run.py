"""Orchestration for one evaluation run over a verified, held-out split.

The dataset is verified before the model is loaded, predictions are made one image at a
time, and the report is written only after every image has been evaluated. A missing
artifact, a class catalog mismatch, or a changed dataset fails the run instead of
producing a report that looks trustworthy.
"""

import platform
from collections.abc import Callable, Mapping, Sequence
from importlib import metadata
from pathlib import Path

from dataset.hashing import file_digest
from evaluation.config import EvaluationConfig, default_report_path
from evaluation.dataset import EvaluationImage, load_split_images
from evaluation.detector import Detector, load_ultralytics_detector
from evaluation.errors import EvaluationError
from evaluation.metrics import Detection, EvaluationMetrics, ImageResult, evaluate_detections
from evaluation.report import EvaluationReport, build_report_document, write_report
from training.split import VerifiedDataset, verify_dataset
from training.errors import TrainingError

DetectorLoader = Callable[[Path, int, float, str], Detector]


def run_evaluation(
    config: EvaluationConfig,
    *,
    report_path: Path | None = None,
    detector: Detector | None = None,
    load_detector: DetectorLoader | None = None,
) -> EvaluationReport:
    """Evaluates one model version and writes its report.

    Tests substitute `detector` or `load_detector`, so the metric and orchestration tests
    never need the Ultralytics runtime or a real artifact.
    """
    dataset = _verify_dataset(config.dataset)
    output = (
        Path(report_path)
        if report_path is not None
        else default_report_path(config.model_version, config.split)
    )
    _check_report_path(output, dataset)

    artifact_sha256, artifact_bytes = _artifact_identity(config.artifact)
    loader = load_detector or load_ultralytics_detector
    loaded = detector if detector is not None else loader(
        config.artifact,
        config.image_size,
        config.confidence_threshold,
        config.device,
    )
    _verify_class_names(loaded.class_names, dataset.class_catalog, config.model_version)

    images = load_split_images(dataset, config.split)
    catalog_size = len(dataset.class_catalog)
    results = tuple(
        _evaluate_image(loaded, image, config, catalog_size) for image in images
    )
    metrics = evaluate_detections(results, dataset.class_catalog, config.iou_threshold)

    document = build_report_document(
        config,
        dataset,
        artifact_sha256=artifact_sha256,
        artifact_bytes=artifact_bytes,
        metrics=metrics,
        runtime=_runtime_versions(),
    )
    write_report(document, output)

    return EvaluationReport(
        path=output,
        document=document,
        metrics=metrics,
        model_version=config.model_version,
        split=config.split,
    )


def _verify_dataset(path: Path) -> VerifiedDataset:
    try:
        return verify_dataset(path)
    except TrainingError as error:
        raise EvaluationError(str(error)) from error


def _check_report_path(path: Path, dataset: VerifiedDataset) -> None:
    if path.resolve().is_relative_to(dataset.root.resolve()):
        raise EvaluationError(
            f"report '{path}' would be written inside the dataset '{dataset.root}'; "
            "choose a path outside it"
        )

    if path.exists() and path.is_dir():
        raise EvaluationError(f"report '{path}' is a directory, not a file")


def _artifact_identity(path: Path) -> tuple[str, int]:
    if not path.is_file():
        raise EvaluationError(f"the model artifact is not there: {path}")

    try:
        digest = file_digest(path)
        size = path.stat().st_size
    except OSError as error:
        raise EvaluationError(f"cannot read the model artifact '{path}': {error}") from error

    return f"sha256:{digest}", size


def _verify_class_names(
    names: Mapping[int, str], catalog: Sequence[str], model_version: str
) -> None:
    expected = {index: key for index, key in enumerate(catalog)}
    actual = dict(names)

    if actual != expected:
        raise EvaluationError(
            f"model version '{model_version}' names classes {actual}, but the dataset "
            f"class catalog is {expected}; refusing to evaluate a model on labels it "
            "was not trained for"
        )


def _evaluate_image(
    detector: Detector,
    image: EvaluationImage,
    config: EvaluationConfig,
    catalog_size: int,
) -> ImageResult:
    try:
        predictions = tuple(detector.predict(image.image_path))
    except Exception as error:
        raise EvaluationError(
            f"could not evaluate image '{image.name}': {error}"
        ) from error

    detections = tuple(
        detection
        for detection in predictions
        if detection.confidence >= config.confidence_threshold
    )
    _verify_prediction_classes(detections, image.name, catalog_size)

    return ImageResult(
        name=image.name,
        detections=detections,
        ground_truths=image.ground_truths,
    )


def _verify_prediction_classes(
    detections: Sequence[Detection], image_name: str, catalog_size: int
) -> None:
    for detection in detections:
        if not 0 <= detection.class_index < catalog_size:
            raise EvaluationError(
                f"image '{image_name}' has a prediction for class index "
                f"{detection.class_index}, which the dataset class catalog does not have"
            )


def _runtime_versions() -> dict[str, str | None]:
    return {
        "python": platform.python_version(),
        "ultralytics": _package_version("ultralytics"),
        "torch": _package_version("torch"),
    }


def _package_version(name: str) -> str | None:
    try:
        return metadata.version(name)
    except metadata.PackageNotFoundError:
        return None
