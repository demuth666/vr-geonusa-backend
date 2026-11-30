"""Exercises evaluation with a real checkpoint where the runtime and artifact exist.

The default test suite and CI install neither, so this skips there. Where they are
installed, one evaluation over a tiny materialized dataset proves the adapter loads the
artifact and the report attributes the run to it.
"""

import os
from pathlib import Path

import pytest

from dataset_support import materialize_dataset
from evaluation import EvaluationConfig, EvaluationError, default_report_path, run_evaluation
from evaluation.detector import UltralyticsDetector, load_ultralytics_detector
from repository import repository_root

GROUPS = {
    "stupa-induk": ("stupa-01", "stupa-02"),
    "pelataran-timur": ("pelataran-01", "pelataran-02"),
    "relief-panel": ("relief-01", "relief-02"),
}


def installed_artifact() -> Path | None:
    """The artifact this environment serves, if any."""
    configured = os.environ.get("ML_MODEL_PATH")
    candidates = (
        [Path(configured)]
        if configured
        else [repository_root() / "artifacts" / "geometry-yolo11s-v1" / "best.pt"]
    )

    return next((path for path in candidates if path.is_file()), None)


def test_a_real_artifact_produces_an_attributed_report(tmp_path: Path) -> None:
    pytest.importorskip("ultralytics")

    artifact = installed_artifact()
    if artifact is None:
        pytest.skip("no model artifact is installed; set ML_MODEL_PATH or fetch one")

    from ultralytics import YOLO

    model = YOLO(str(artifact))
    names = {int(index): str(name) for index, name in model.names.items()}
    classes = tuple(names[index] for index in sorted(names))

    dataset, split = materialize_dataset(tmp_path, GROUPS, classes=classes)
    config = EvaluationConfig(
        dataset=dataset,
        artifact=artifact,
        model_version="smoke-evaluation-v1",
        image_size=320,
        device="cpu",
    )

    report = run_evaluation(
        config,
        report_path=tmp_path / "report.json",
        detector=UltralyticsDetector(
            model=model,
            image_size=320,
            confidence_threshold=config.confidence_threshold,
            device=config.device,
        ),
    )

    document = report.document
    assert document["experiment"]["model_version"] == "smoke-evaluation-v1"
    assert document["dataset"]["class_catalog"] == list(classes)
    assert document["dataset"]["split_digest"] == split.digest
    assert document["results"]["images"] == len(split.splits["test"].images)
    assert 0.0 <= document["results"]["macro_f1"] <= 1.0

    matrix = document["results"]["confusion_matrix"]
    assert matrix["labels"] == [*classes, "background"]
    assert len(matrix["matrix"]) == len(classes) + 1
    assert all(len(row) == len(classes) + 1 for row in matrix["matrix"])
    assert report.path == tmp_path / "report.json"
    assert report.path.is_file()
    assert default_report_path("smoke-evaluation-v1", "test").name == "evaluation-test.json"


def test_a_corrupt_artifact_is_a_controlled_evaluation_error(tmp_path: Path) -> None:
    pytest.importorskip("ultralytics")

    corrupt = tmp_path / "corrupt.pt"
    corrupt.write_bytes(b"this is not a checkpoint")

    with pytest.raises(EvaluationError, match="could not be loaded"):
        load_ultralytics_detector(corrupt, 64, 0.25)


def test_the_real_artifact_loads_through_the_loader() -> None:
    pytest.importorskip("ultralytics")

    artifact = installed_artifact()
    if artifact is None:
        pytest.skip("no model artifact is installed; set ML_MODEL_PATH or fetch one")

    detector = load_ultralytics_detector(artifact, 64, 0.25)

    assert detector.class_names
