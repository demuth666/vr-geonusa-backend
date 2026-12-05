import hashlib
import json
import os
import subprocess
import sys
from pathlib import Path

import pytest
from PIL import Image

import evaluation.run as run_module
from dataset_support import materialize_dataset
from evaluation import (
    Box,
    Detection,
    EvaluationConfig,
    EvaluationError,
    default_report_path,
    run_evaluation,
)

SERVICES_ML = Path(__file__).resolve().parents[1]
VERSION = "geometry-detector-test-v1"


def perfect_predictions(image: Path) -> tuple[Detection, ...]:
    """The dataset fixture labels every crop class 0, centred, at 20% of each edge."""
    with Image.open(image) as opened:
        width, height = opened.size

    return (
        Detection(
            class_index=0,
            confidence=0.9,
            box=Box(
                left=0.4 * width,
                top=0.4 * height,
                right=0.6 * width,
                bottom=0.6 * height,
            ),
        ),
    )


class FakeDetector:
    """A substituted detector: no artifact, no Ultralytics, just predictions."""

    def __init__(
        self,
        predictions=perfect_predictions,
        class_names: dict[int, str] | None = None,
    ) -> None:
        self.class_names = (
            {0: "stupa", 1: "relief"} if class_names is None else class_names
        )
        self._predictions = predictions
        self.calls: list[Path] = []

    def predict(self, image: Path) -> tuple[Detection, ...]:
        self.calls.append(image)
        source = self._predictions(image) if callable(self._predictions) else self._predictions

        return tuple(source)


def artifact(tmp_path: Path, payload: bytes = b"model weights") -> Path:
    path = tmp_path / "model.pt"
    path.write_bytes(payload)

    return path


def config(
    dataset: Path, model: Path, **overrides: object
) -> EvaluationConfig:
    settings: dict[str, object] = {
        "dataset": dataset,
        "artifact": model,
        "model_version": VERSION,
        **overrides,
    }

    return EvaluationConfig(**settings)


def report_document(path: Path) -> dict[str, object]:
    return json.loads(path.read_text(encoding="utf-8"))


def test_a_perfect_run_writes_a_reproducible_report_with_per_class_metrics(
    tmp_path: Path,
) -> None:
    dataset, split = materialize_dataset(tmp_path)
    model = artifact(tmp_path)
    detector = FakeDetector()
    report_path = tmp_path / "report.json"

    report = run_evaluation(
        config(dataset, model), report_path=report_path, detector=detector
    )
    document = report_document(report_path)

    assert document == report.document
    assert document["schema_version"] == 1
    experiment = document["experiment"]
    assert experiment["model_version"] == VERSION
    assert experiment["artifact"]["sha256"] == (
        "sha256:" + hashlib.sha256(model.read_bytes()).hexdigest()
    )
    assert experiment["artifact"]["bytes"] == len(model.read_bytes())
    assert experiment["evaluation"]["split"] == "test"
    assert experiment["evaluation"]["confidence_threshold"] == 0.25
    assert experiment["evaluation"]["iou_threshold"] == 0.5
    assert experiment["evaluation"]["image_size"] == 640
    assert experiment["evaluation"]["device"] == "cpu"
    assert experiment["evaluation"]["matching"]
    assert experiment["evaluation"]["macro_f1_scope"]

    recorded_dataset = document["dataset"]
    assert recorded_dataset["dataset_digest"] == split.dataset_digest
    assert recorded_dataset["content_digest"] == split.content_digest
    assert recorded_dataset["split_digest"] == split.digest
    assert recorded_dataset["split"] == "test"
    assert recorded_dataset["class_catalog"] == list(split.class_catalog)
    assert recorded_dataset["class_distribution"] == split.splits["test"].class_distribution
    assert recorded_dataset["counts"] == split.splits["test"].counts

    results = document["results"]
    assert results["images"] == len(split.splits["test"].images)
    assert results["ground_truths"] == len(split.splits["test"].images)
    assert results["predictions"] == len(split.splits["test"].images)
    assert results["true_positives"] == len(split.splits["test"].images)
    assert results["false_positives"] == 0
    assert results["false_negatives"] == 0
    assert results["macro_f1"] == pytest.approx(1.0)

    metrics = report.metrics
    assert metrics.classes[0].class_key == "stupa"
    assert metrics.classes[0].precision == pytest.approx(1.0)
    assert metrics.classes[0].recall == pytest.approx(1.0)
    assert metrics.classes[0].f1 == pytest.approx(1.0)
    assert metrics.classes[1].support == 0
    assert metrics.labels == ("stupa", "relief", "background")
    assert len(metrics.confusion) == 3

    assert [path.stem for path in detector.calls] == list(
        split.splits["test"].images
    )


def test_the_requested_split_is_the_only_one_evaluated(tmp_path: Path) -> None:
    dataset, split = materialize_dataset(tmp_path)
    detector = FakeDetector()

    report = run_evaluation(
        config(dataset, artifact(tmp_path), split="val"),
        report_path=tmp_path / "report.json",
        detector=detector,
    )

    assert report.split == "val"
    assert report.document["dataset"]["split"] == "val"
    assert [path.stem for path in detector.calls] == list(split.splits["val"].images)


def test_the_confidence_floor_filters_predictions_before_matching(tmp_path: Path) -> None:
    dataset, split = materialize_dataset(tmp_path)

    def with_weak_prediction(image: Path) -> tuple[Detection, ...]:
        return (
            *perfect_predictions(image),
            Detection(
                class_index=0,
                confidence=0.2,
                box=Box(left=0, top=0, right=1, bottom=1),
            ),
        )

    report = run_evaluation(
        config(dataset, artifact(tmp_path), confidence_threshold=0.5),
        report_path=tmp_path / "report.json",
        detector=FakeDetector(with_weak_prediction),
    )

    assert report.metrics.predictions == len(split.splits["test"].images)
    assert report.metrics.false_positives == 0


def test_a_model_whose_classes_do_not_match_the_dataset_is_refused(
    tmp_path: Path,
) -> None:
    dataset, _ = materialize_dataset(tmp_path)
    detector = FakeDetector(class_names={0: "relief", 1: "stupa"})
    report_path = tmp_path / "report.json"

    with pytest.raises(EvaluationError, match="names classes"):
        run_evaluation(
            config(dataset, artifact(tmp_path)),
            report_path=report_path,
            detector=detector,
        )

    assert detector.calls == []
    assert not report_path.exists()


def test_a_prediction_outside_the_catalog_is_refused(tmp_path: Path) -> None:
    dataset, _ = materialize_dataset(tmp_path)
    detector = FakeDetector(
        predictions=(
            Detection(
                class_index=2,
                confidence=0.9,
                box=Box(left=0, top=0, right=1, bottom=1),
            ),
        )
    )
    report_path = tmp_path / "report.json"

    with pytest.raises(EvaluationError, match="class index"):
        run_evaluation(
            config(dataset, artifact(tmp_path)),
            report_path=report_path,
            detector=detector,
        )

    assert not report_path.exists()


def test_a_changed_dataset_is_refused_before_the_model_is_asked(
    tmp_path: Path,
) -> None:
    dataset, split = materialize_dataset(tmp_path)
    crop = split.splits["test"].images[0]
    label = dataset / "labels" / "test" / f"{crop}.txt"
    label.write_text("0 0.5 0.5 0.2 0.2\n0 0.5 0.5 0.2 0.2\n", encoding="utf-8")

    detector = FakeDetector()
    report_path = tmp_path / "report.json"

    with pytest.raises(EvaluationError, match="content digest"):
        run_evaluation(
            config(dataset, artifact(tmp_path)),
            report_path=report_path,
            detector=detector,
        )

    assert detector.calls == []
    assert not report_path.exists()


def test_a_missing_artifact_is_refused_before_inference(tmp_path: Path) -> None:
    dataset, _ = materialize_dataset(tmp_path)
    detector = FakeDetector()
    report_path = tmp_path / "report.json"

    with pytest.raises(EvaluationError, match="artifact"):
        run_evaluation(
            config(dataset, tmp_path / "missing.pt"),
            report_path=report_path,
            detector=detector,
        )

    assert detector.calls == []
    assert not report_path.exists()


def test_a_report_inside_the_dataset_is_refused(tmp_path: Path) -> None:
    dataset, _ = materialize_dataset(tmp_path)
    detector = FakeDetector()
    report_path = dataset / "report.json"

    with pytest.raises(EvaluationError, match="inside the dataset"):
        run_evaluation(
            config(dataset, artifact(tmp_path)),
            report_path=report_path,
            detector=detector,
        )

    assert detector.calls == []
    assert not report_path.exists()


def test_the_default_report_lands_in_the_ignored_reports_area() -> None:
    path = default_report_path(VERSION, "test")

    assert path.parent.name == VERSION
    assert path.parent.parent.name == "reports"
    assert path.name == "evaluation-test.json"


@pytest.mark.parametrize(
    "overrides",
    [
        {"split": "holdout"},
        {"confidence_threshold": -0.1},
        {"confidence_threshold": 1.1},
        {"iou_threshold": 0.0},
        {"iou_threshold": 1.1},
        {"image_size": 0},
        {"device": " "},
        {"model_version": "../escape"},
    ],
)
def test_invalid_configuration_is_refused(tmp_path: Path, overrides: dict[str, object]) -> None:
    with pytest.raises(EvaluationError):
        config(tmp_path / "dataset", tmp_path / "model.pt", **overrides)


def test_the_cli_evaluates_and_names_the_report(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
    capsys: pytest.CaptureFixture[str],
) -> None:
    from evaluation.__main__ import main

    dataset, _ = materialize_dataset(tmp_path)
    detector = FakeDetector()
    monkeypatch.setattr(
        run_module,
        "load_ultralytics_detector",
        lambda artifact, image_size, confidence, device: detector,
    )
    report_path = tmp_path / "cli-report.json"

    exit_code = main(
        [
            "--dataset",
            str(dataset),
            "--artifact",
            str(artifact(tmp_path)),
            "--model-version",
            VERSION,
            "--output",
            str(report_path),
        ]
    )

    assert exit_code == 0
    assert report_path.is_file()
    output = capsys.readouterr().out
    assert VERSION in output
    assert "macro F1" in output
    assert "stupa" in output
    assert str(report_path) in output


def test_the_cli_requires_dataset_artifact_and_model_version(tmp_path: Path) -> None:
    from evaluation.__main__ import main

    with pytest.raises(SystemExit) as raised:
        main(["--dataset", str(tmp_path)])

    assert raised.value.code == 2


def test_the_cli_reports_a_failed_evaluation_without_a_report(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
    capsys: pytest.CaptureFixture[str],
) -> None:
    from evaluation.__main__ import main

    dataset, _ = materialize_dataset(tmp_path)
    detector = FakeDetector(class_names={0: "other", 1: "relief"})
    monkeypatch.setattr(
        run_module,
        "load_ultralytics_detector",
        lambda artifact, image_size, confidence, device: detector,
    )
    report_path = tmp_path / "failed.json"

    exit_code = main(
        [
            "--dataset",
            str(dataset),
            "--artifact",
            str(artifact(tmp_path)),
            "--model-version",
            VERSION,
            "--output",
            str(report_path),
        ]
    )

    assert exit_code == 1
    assert "names classes" in capsys.readouterr().err
    assert not report_path.exists()


def test_evaluation_never_imports_the_runtime_api_or_ultralytics() -> None:
    script = (
        "import sys, evaluation; "
        "print(sorted(m for m in sys.modules "
        "if m == 'app' or m.startswith(('app.', 'fastapi', 'ultralytics'))))"
    )

    result = subprocess.run(
        [sys.executable, "-c", script],
        cwd=SERVICES_ML,
        capture_output=True,
        text=True,
        env={**os.environ, "PYTHONPATH": str(SERVICES_ML)},
    )

    assert result.returncode == 0, result.stderr
    assert result.stdout.strip() == "[]"
