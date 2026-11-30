"""Evaluation of a versioned detector on a verified, held-out dataset split.

This package is deliberately separate from the runtime API: it reads only what the split
stage wrote, runs the model through a small adapter, and writes a reproducible report with
per-class metrics and a confusion matrix. The runtime service never imports it.
"""

from evaluation.config import (
    DEFAULT_CONFIDENCE_THRESHOLD,
    DEFAULT_DEVICE,
    DEFAULT_IMAGE_SIZE,
    DEFAULT_IOU_THRESHOLD,
    DEFAULT_SPLIT,
    EvaluationConfig,
    default_report_path,
)
from evaluation.dataset import EvaluationImage, load_split_images
from evaluation.detector import Detector, UltralyticsDetector, load_ultralytics_detector
from evaluation.errors import EvaluationError
from evaluation.metrics import (
    BACKGROUND,
    Box,
    ClassMetrics,
    Detection,
    EvaluationMetrics,
    GroundTruth,
    ImageResult,
    evaluate_detections,
)
from evaluation.report import (
    MACRO_F1_SCOPE,
    MATCHING_POLICY,
    REPORT_SCHEMA_VERSION,
    EvaluationReport,
    build_report_document,
    write_report,
)
from evaluation.run import run_evaluation

__all__ = [
    "BACKGROUND",
    "Box",
    "ClassMetrics",
    "DEFAULT_CONFIDENCE_THRESHOLD",
    "DEFAULT_DEVICE",
    "DEFAULT_IMAGE_SIZE",
    "DEFAULT_IOU_THRESHOLD",
    "DEFAULT_SPLIT",
    "Detection",
    "Detector",
    "EvaluationConfig",
    "EvaluationError",
    "EvaluationImage",
    "EvaluationMetrics",
    "EvaluationReport",
    "GroundTruth",
    "ImageResult",
    "MACRO_F1_SCOPE",
    "MATCHING_POLICY",
    "REPORT_SCHEMA_VERSION",
    "UltralyticsDetector",
    "build_report_document",
    "default_report_path",
    "evaluate_detections",
    "load_split_images",
    "load_ultralytics_detector",
    "run_evaluation",
    "write_report",
]
