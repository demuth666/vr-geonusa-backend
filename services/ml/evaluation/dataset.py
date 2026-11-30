"""Reading the held-out split of a verified dataset into evaluation inputs."""

import math
from dataclasses import dataclass
from pathlib import Path

from PIL import Image

from dataset.split import SPLITS
from evaluation.errors import EvaluationError
from evaluation.metrics import Box, GroundTruth
from training.split import VerifiedDataset

COORDINATE_TOLERANCE = 1e-9
"""Absorbs float round-off when a normalized box touches an image edge."""


@dataclass(frozen=True)
class EvaluationImage:
    """One image from the chosen split, with annotations in the image's own pixels."""

    name: str
    image_path: Path
    ground_truths: tuple[GroundTruth, ...]


def load_split_images(
    dataset: VerifiedDataset, split: str
) -> tuple[EvaluationImage, ...]:
    """Reads the split in manifest order, failing on anything training would refuse."""
    if split not in SPLITS:
        raise EvaluationError(f"unknown evaluation split {split!r}")

    summary = dataset.manifest.splits[split]
    expected = set(summary.images)
    images = _crop_files(
        dataset.root / "images" / split,
        suffix=None,
        subject=f"dataset '{dataset.root}' split '{split}' images",
    )
    labels = _crop_files(
        dataset.root / "labels" / split,
        suffix=".txt",
        subject=f"dataset '{dataset.root}' split '{split}' labels",
    )
    _compare(expected, images, "image", split)
    _compare(expected, labels, "label", split)

    catalog = dataset.class_catalog
    loaded: list[EvaluationImage] = []

    for name in summary.images:
        image_path = images[name]
        width, height = _image_size(image_path)
        ground_truths = _read_labels(labels[name], width, height, catalog)

        loaded.append(
            EvaluationImage(
                name=name,
                image_path=image_path,
                ground_truths=ground_truths,
            )
        )

    return tuple(loaded)


def _crop_files(directory: Path, *, suffix: str | None, subject: str) -> dict[str, Path]:
    if not directory.is_dir():
        raise EvaluationError(f"{subject} directory is missing: {directory}")

    files: dict[str, Path] = {}
    for path in sorted(directory.iterdir()):
        if not path.is_file() or path.name.startswith("."):
            continue
        if suffix is not None and path.suffix != suffix:
            continue

        if path.stem in files:
            raise EvaluationError(
                f"{subject} contains more than one file for crop '{path.stem}'"
            )
        files[path.stem] = path

    return files


def _compare(
    expected: set[str], files: dict[str, Path], kind: str, split: str
) -> None:
    missing = sorted(expected - set(files))
    if missing:
        raise EvaluationError(
            f"split '{split}' is missing {kind}(s) the manifest lists: "
            + ", ".join(missing)
        )

    extra = sorted(set(files) - expected)
    if extra:
        raise EvaluationError(
            f"split '{split}' contains {kind}(s) the manifest does not list: "
            + ", ".join(extra)
        )


def _image_size(path: Path) -> tuple[int, int]:
    try:
        with Image.open(path) as image:
            width, height = image.size
    except (Image.DecompressionBombError, OSError) as error:
        raise EvaluationError(f"cannot read image '{path}': {error}") from error

    if width <= 0 or height <= 0:
        raise EvaluationError(f"image '{path}' has no pixels to evaluate")

    return width, height


def _read_labels(
    path: Path,
    width: int,
    height: int,
    catalog: tuple[str, ...],
) -> tuple[GroundTruth, ...]:
    try:
        text = path.read_text(encoding="utf-8-sig")
    except (OSError, UnicodeDecodeError) as error:
        raise EvaluationError(f"cannot read label '{path}': {error}") from error

    lines = text.splitlines()
    # A final newline is not an annotation line. Interior blank lines are malformed.
    while lines and not lines[-1].strip():
        lines.pop()

    annotations: list[GroundTruth] = []

    for number, line in enumerate(lines, 1):
        subject = f"label '{path}' line {number}"
        fields = line.split()

        if len(fields) != 5:
            raise EvaluationError(
                f"{subject} must have 5 fields "
                f"(class_index x_center y_center width height), got {len(fields)}"
            )

        class_index = _class_index(fields[0], catalog, subject)
        x_center, y_center, box_width, box_height = (
            _number(name, raw, subject)
            for name, raw in zip(
                ("x_center", "y_center", "width", "height"), fields[1:], strict=True
            )
        )

        for name, value in (
            ("x_center", x_center),
            ("y_center", y_center),
            ("width", box_width),
            ("height", box_height),
        ):
            if not 0.0 <= value <= 1.0:
                raise EvaluationError(
                    f"{subject} has {name} {value}, outside the normalized 0..1 range"
                )

        if box_width <= 0.0 or box_height <= 0.0:
            raise EvaluationError(
                f"{subject} has zero or negative width/height; a box needs positive area"
            )

        if not _fits_normalized_image(x_center, y_center, box_width, box_height):
            raise EvaluationError(f"{subject} extends outside the normalized image")

        annotations.append(
            GroundTruth(
                class_index=class_index,
                box=_pixel_box(
                    x_center, y_center, box_width, box_height, width, height
                ),
            )
        )

    return tuple(annotations)


def _class_index(raw: str, catalog: tuple[str, ...], subject: str) -> int:
    try:
        class_index = int(raw)
    except ValueError as error:
        raise EvaluationError(
            f"{subject} has a non-integer class index '{raw}'"
        ) from error

    if not 0 <= class_index < len(catalog):
        raise EvaluationError(
            f"{subject} uses class index {class_index}, but the class catalog has "
            f"{len(catalog)} classes"
        )

    return class_index


def _number(name: str, raw: str, subject: str) -> float:
    try:
        value = float(raw)
    except ValueError as error:
        raise EvaluationError(f"{subject} has a non-numeric {name} '{raw}'") from error

    if not math.isfinite(value):
        raise EvaluationError(f"{subject} has a non-finite {name} '{raw}'")

    return value


def _fits_normalized_image(
    x_center: float, y_center: float, width: float, height: float
) -> bool:
    return (
        x_center - width / 2.0 >= -COORDINATE_TOLERANCE
        and x_center + width / 2.0 <= 1.0 + COORDINATE_TOLERANCE
        and y_center - height / 2.0 >= -COORDINATE_TOLERANCE
        and y_center + height / 2.0 <= 1.0 + COORDINATE_TOLERANCE
    )


def _pixel_box(
    x_center: float,
    y_center: float,
    width: float,
    height: float,
    image_width: int,
    image_height: int,
) -> Box:
    return Box(
        left=_clamp((x_center - width / 2.0) * image_width, image_width),
        top=_clamp((y_center - height / 2.0) * image_height, image_height),
        right=_clamp((x_center + width / 2.0) * image_width, image_width),
        bottom=_clamp((y_center + height / 2.0) * image_height, image_height),
    )


def _clamp(value: float, limit: int) -> float:
    return min(max(value, 0.0), float(limit))
