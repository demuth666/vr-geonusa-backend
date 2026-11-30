"""The reproducible report one evaluation run writes."""

from dataclasses import dataclass
from pathlib import Path

from dataset.manifest import write_json
from evaluation.config import EvaluationConfig
from evaluation.metrics import EvaluationMetrics
from training.split import VerifiedDataset

REPORT_SCHEMA_VERSION = 1
MATCHING_POLICY = (
    "class-agnostic greedy matching by descending confidence; a prediction matches the "
    "unmatched annotation with the highest IoU at or above the threshold"
)
MACRO_F1_SCOPE = "classes with ground truth or predictions in this split"


@dataclass(frozen=True)
class EvaluationReport:
    """A written report, with the metrics the CLI summarizes."""

    path: Path
    document: dict[str, object]
    metrics: EvaluationMetrics
    model_version: str
    split: str


def build_report_document(
    config: EvaluationConfig,
    dataset: VerifiedDataset,
    *,
    artifact_sha256: str,
    artifact_bytes: int,
    metrics: EvaluationMetrics,
    runtime: dict[str, str | None],
) -> dict[str, object]:
    """Builds the stable JSON document that records the experiment and its result."""
    summary = dataset.manifest.splits[config.split]

    return {
        "schema_version": REPORT_SCHEMA_VERSION,
        "experiment": {
            "model_version": config.model_version,
            "artifact": {
                "path": str(config.artifact.resolve()),
                "sha256": artifact_sha256,
                "bytes": artifact_bytes,
            },
            "evaluation": {
                "split": config.split,
                "confidence_threshold": config.confidence_threshold,
                "iou_threshold": config.iou_threshold,
                "image_size": config.image_size,
                "device": config.device,
                "matching": MATCHING_POLICY,
                "macro_f1_scope": MACRO_F1_SCOPE,
            },
            "runtime": dict(runtime),
        },
        "dataset": {
            "path": str(dataset.root.resolve()),
            "dataset_digest": dataset.dataset_digest,
            "content_digest": dataset.content_digest,
            "split_digest": dataset.split_digest,
            "split": config.split,
            "split_seed": dataset.seed,
            "split_ratios": dataset.ratios,
            "class_catalog": list(dataset.class_catalog),
            "class_distribution": dict(summary.class_distribution),
            "counts": dict(summary.counts),
        },
        "results": {
            "images": metrics.images,
            "ground_truths": metrics.ground_truths,
            "predictions": metrics.predictions,
            "true_positives": metrics.true_positives,
            "false_positives": metrics.false_positives,
            "false_negatives": metrics.false_negatives,
            "macro_f1": metrics.macro_f1,
            "classes": [
                {
                    "class_index": entry.class_index,
                    "class_key": entry.class_key,
                    "support": entry.support,
                    "predicted": entry.predicted,
                    "true_positives": entry.true_positives,
                    "false_positives": entry.false_positives,
                    "false_negatives": entry.false_negatives,
                    "precision": entry.precision,
                    "recall": entry.recall,
                    "f1": entry.f1,
                }
                for entry in metrics.classes
            ],
            "confusion_matrix": {
                "rows": "ground_truth",
                "columns": "prediction",
                "labels": list(metrics.labels),
                "matrix": [list(row) for row in metrics.confusion],
            },
        },
    }


def write_report(document: dict[str, object], path: Path) -> None:
    write_json(document, path)
