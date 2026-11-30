"""Command line entry point for evaluating a detector on a held-out dataset split."""

import argparse
import sys
from collections.abc import Sequence
from pathlib import Path

from dataset.split import SPLITS
from evaluation.config import (
    DEFAULT_CONFIDENCE_THRESHOLD,
    DEFAULT_DEVICE,
    DEFAULT_IMAGE_SIZE,
    DEFAULT_IOU_THRESHOLD,
    DEFAULT_SPLIT,
    EvaluationConfig,
)
from evaluation.errors import EvaluationError
from evaluation.run import run_evaluation


def main(argv: Sequence[str] | None = None) -> int:
    arguments = _parser().parse_args(argv)

    try:
        config = EvaluationConfig(
            dataset=arguments.dataset,
            artifact=arguments.artifact,
            model_version=arguments.model_version,
            split=arguments.split,
            confidence_threshold=arguments.confidence,
            iou_threshold=arguments.iou,
            image_size=arguments.image_size,
            device=arguments.device,
        )
        report = run_evaluation(config, report_path=arguments.output)
    except EvaluationError as error:
        print(f"error: {error}", file=sys.stderr)
        return 1
    except OSError as error:
        print(f"error: cannot write the evaluation report: {error}", file=sys.stderr)
        return 1

    metrics = report.metrics
    print(
        f"Evaluated model version '{report.model_version}' on the {report.split} split: "
        f"{metrics.images} images, {metrics.ground_truths} boxes, "
        f"{metrics.predictions} predictions; macro F1 {metrics.macro_f1:.4f}."
    )

    for entry in metrics.classes:
        if entry.support == 0 and entry.predicted == 0:
            continue
        print(
            f"  {entry.class_key}: precision {entry.precision:.4f} "
            f"recall {entry.recall:.4f} F1 {entry.f1:.4f} "
            f"(support {entry.support}, predicted {entry.predicted})"
        )

    print(f"Wrote {report.path}.")

    return 0


def _parser() -> argparse.ArgumentParser:
    parser = argparse.ArgumentParser(
        prog="python -m evaluation",
        description=(
            "Evaluate a versioned detector on a verified, leakage-free dataset split and "
            "write a reproducible report with per-class metrics and a confusion matrix."
        ),
    )
    parser.add_argument(
        "--dataset",
        type=Path,
        required=True,
        help=(
            "materialized dataset directory containing images/, labels/, data.yaml, "
            "and split-manifest.json"
        ),
    )
    parser.add_argument(
        "--artifact",
        type=Path,
        required=True,
        help="model checkpoint to evaluate, recorded with its checksum",
    )
    parser.add_argument(
        "--model-version",
        required=True,
        help="version the artifact is attributed to in the report",
    )
    parser.add_argument(
        "--split",
        choices=SPLITS,
        default=DEFAULT_SPLIT,
        help=f"split to evaluate (default: {DEFAULT_SPLIT})",
    )
    parser.add_argument(
        "--confidence",
        type=float,
        default=DEFAULT_CONFIDENCE_THRESHOLD,
        help=f"prediction confidence floor (default: {DEFAULT_CONFIDENCE_THRESHOLD})",
    )
    parser.add_argument(
        "--iou",
        type=float,
        default=DEFAULT_IOU_THRESHOLD,
        help=f"matching IoU threshold (default: {DEFAULT_IOU_THRESHOLD})",
    )
    parser.add_argument(
        "--image-size",
        type=int,
        default=DEFAULT_IMAGE_SIZE,
        help=f"model input edge length (default: {DEFAULT_IMAGE_SIZE})",
    )
    parser.add_argument(
        "--device",
        default=DEFAULT_DEVICE,
        help=f"Ultralytics inference device (default: {DEFAULT_DEVICE})",
    )
    parser.add_argument(
        "--output",
        type=Path,
        default=None,
        help=(
            "report path (default: reports/<model-version>/evaluation-<split>.json "
            "at the repository root)"
        ),
    )

    return parser


if __name__ == "__main__":
    raise SystemExit(main())
