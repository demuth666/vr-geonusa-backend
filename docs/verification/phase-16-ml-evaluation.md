# Phase 16 — ML evaluation

Date: 2026-11-30

Branch: `phase-16-ml-evaluation`

This phase adds an evaluation stage separate from the runtime API. It reads the
materialized split written by `python -m dataset split`, runs the model through a small
Ultralytics adapter, and writes a reproducible JSON report. The runtime service never
imports it.

## What the report contains

- Artifact path, SHA-256, and size.
- Dataset, content, and split digests, split seed and ratios, class catalog, split class
  distribution, and split counts.
- Split, confidence floor, matching IoU, image size, device, matching policy, and macro
  F1 scope.
- Python, Ultralytics, and PyTorch versions.
- Image, annotation, prediction, true-positive, false-positive, and false-negative counts.
- Per-class support, predicted count, TP/FP/FN, precision, recall, and F1.
- Macro F1 over classes that have ground truth or predictions in the split.
- A confusion matrix with one row and column per class plus `background`. Rows are ground
  truth, columns are predictions; the background column is a missed annotation, and the
  background row is a false positive.

Matching is class-agnostic and greedy by descending confidence. A prediction matches the
unmatched annotation with the highest IoU at or above the threshold. A cross-class match
is recorded in the confusion matrix and counts as a false positive for the predicted
class and a false negative for the annotated class.

## Commands

```bash
cd services/ml
python -m evaluation --dataset ../../datasets/borobudur \
  --artifact ../../artifacts/geometry-yolo11s-v1/best.pt \
  --model-version geometry-yolo11s-v1
```

The default report path is the ignored
`reports/<model-version>/evaluation-<split>.json`; `--output` overrides it. The run
verifies the split manifest, content digest, `data.yaml`, and leakage rules before the
model is loaded, and refuses a model whose class names do not match the dataset catalog.

## Verification

```bash
docker compose exec -T ml pytest \
  --ignore=tests/test_real_evaluation.py \
  --ignore=tests/test_real_inference.py -q
# 200 passed, 1 skipped (training smoke: no base checkpoint installed)

docker compose exec -T ml pytest tests/test_real_inference.py -q
# 2 passed

docker compose exec -T ml pytest tests/test_real_evaluation.py -q
# 3 passed
```

`test_real_evaluation.py` loads the served `artifacts/geometry-yolo11s-v1/best.pt` and
evaluates it over a tiny materialized eight-class dataset. It proves the real adapter,
class-catalog check, and report writing; it is not an accuracy claim. The same module
checks the real artifact through the loader and that a corrupt artifact is reported as a
controlled evaluation error.

The image change was checked without the multi-gigabyte YOLO install:

```bash
docker build -f infrastructure/docker/ml.Dockerfile \
  --build-arg INSTALL_YOLO=false -t vr-geonusa-ml:evaluation-check .
docker run --rm vr-geonusa-ml:evaluation-check python -m evaluation --help
```

The image imports `evaluation` and starts the CLI without Ultralytics installed, which
proves the adapter stays opt-in.

## Not yet run

The actual held-out test-split metrics have not been produced: this checkout has no
materialized `datasets/` directory. The command above should be run after the dataset is
exported and split; the report will then contain the real per-class metrics and matrix.
The serving image also still needs a normal `docker compose build ml` with
`INSTALL_YOLO=true` so the new package is baked into the image; the base Python image
digest changed, so that rebuild re-downloads PyTorch.
