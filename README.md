# VR-GeoNusa

Backend and Machine Learning foundation for the Borobudur-only VR-GeoNusa project.

## Requirements

- Docker Engine
- Docker Compose v2

PHP, Composer, Python, PostgreSQL, Redis, and MinIO run inside Docker.

## Bootstrap

```bash
cp .env.example .env
cp apps/api/.env.example apps/api/.env
docker compose build
docker compose run --rm --no-deps api php artisan key:generate --show
docker compose up -d --wait
docker compose exec -T api php artisan migrate --force
```

Replace the placeholder passwords in `.env`, then copy the generated application key into
`APP_KEY` in `apps/api/.env` before starting the services.
Docker Compose creates the public development panorama bucket automatically before the API starts.

## Services

| Service | URL |
| --- | --- |
| Laravel API | <http://127.0.0.1:8000/api/v1/health> |
| Filament admin | <http://127.0.0.1:8000/admin> |
| ML service | <http://127.0.0.1:8001/health> |
| MinIO API | <http://127.0.0.1:9000> |
| MinIO console | <http://127.0.0.1:9001> |

Set `ADMIN_EMAIL` and `ADMIN_PASSWORD` in `apps/api/.env`, then create or update
the first super-admin after running migrations:

```bash
docker compose run --rm api php artisan db:seed --class=AdminUserSeeder --force
```

### Student demo data

`DatabaseSeeder` also runs `DemoLearningSeeder` in `local`/`testing`. It creates a
`ResearchParticipant` for the seeded student, a published
`LearningExperienceRevision`, and the `dummy-v1` ML class mapping needed by the
dummy detector. With that in place the seeded student
(`student@example.test` / `student`) can complete one learning session
end-to-end through the REST API:

```bash
docker compose exec -T api php artisan migrate --seed --force
```

The frontend reads the student's `respondent_code` from `GET /api/v1/me` and
sends it automatically when starting a session.

The seeded cover and panorama URLs point at objects in the `vr-geonusa-dev`
bucket. For a local demo, upload the images from the frontend repository's
`public/assets/images` and `public/panorama` folders (or use the Filament
upload fields); otherwise the API returns URLs that 404 even though the
database rows are correct.

## ML detector

The ML service serves either detector, selected by `ML_DETECTOR`:

- `dummy` (default) answers with a fixed prediction, so tests, CI, and environments
  without a model artifact keep working.
- `yolo` loads the artifact at `ML_MODEL_PATH` once at startup, before the service
  accepts traffic, and serves it on the same `/v1/predict` route and in the same
  response shape.

`/health` reports which detector the running service is serving and whether real
inference is available, without having to read the service's source:

```json
{"data": {"status": "ok", "detector": "yolo", "model_version": "yolov8n-coco-v1", "reason": null}}
```

### Run the real detector from a fresh clone

The model artifact is not committed to the repository. Fetch the pinned release asset
into `artifacts/`, the directory the ML container mounts read-only, and verify it
against its checksum:

```bash
docker compose --profile artifacts run --rm ml-artifacts
```

Then enable the detector in `.env` — a fresh `.env` already names the artifact the fetch
installed — and rebuild, because the image carries Ultralytics and PyTorch, a
multi-gigabyte install, only when asked:

```bash
INSTALL_YOLO=true
ML_DETECTOR=yolo
ML_MODEL_PATH=/app/artifacts/yolov8n.pt
ML_MODEL_VERSION=yolov8n-coco-v1

docker compose build ml
docker compose up -d --wait
```

`ML_MODEL_VERSION` is reported on every prediction and recorded by Laravel against the
inference run, so it must identify the artifact. The fetch is reproducible: the URL and
SHA-256 in `.env` pin the exact bytes, an artifact that is already there is kept, and
one that does not match the pin is never silently replaced. To serve a different
checkpoint, put it in `artifacts/` and point `ML_MODEL_PATH` and `ML_MODEL_VERSION` at
it.

### When the model is missing

An artifact that is missing, unreadable, or corrupt does not stop the service. It still
starts and serves `/health`, reporting the degraded state and the reason:

```json
{"data": {"status": "degraded", "detector": "yolo", "model_version": null, "reason": "ML_MODEL_PATH does not point at a file: /app/artifacts/yolov8n.pt"}}
```

Prediction requests answer `503` with a controlled error, which Laravel records as a
failed inference run and returns to the client as `502`. Nothing crashes, hangs, or
answers with a stack trace, and health keeps answering `200` while the process is up,
so a deployment without a usable artifact stays observable instead of crash-looping.
The dummy detector remains the supported way to run the stack without an artifact at
all.

### Map detector class keys to geometry shapes

A prediction resolves a detector class key only when the reported model version has an
ML Class Mapping to a Geometry Shape. Super admins manage those mappings at
`/admin/ml-class-mappings`; researchers and teachers can view them.

The V1 geometry detector's eight class keys are seeded explicitly, after
`BorobudurSeeder` has created the shapes:

```bash
docker compose exec -T api php artisan db:seed --class=GeometryDetectorSeeder --force
```

The seeder is idempotent and is not part of `DatabaseSeeder`. Its version must match the
ML service's `ML_MODEL_VERSION`, because mappings are scoped to one model version; update
the constant when serving a different artifact. A class key that is not mapped stays a
stored detection with `geometry_shape: null`; it is never guessed.

## Dataset preparation

Phase 15 dataset tooling lives in `services/ml/dataset/`, and model training lives in
`services/ml/training/`. The runtime service never imports either, and neither reads an
Inference Run image or touches PostgreSQL. The dataset tooling validates an external
YOLO-style export before any split or training work begins. The ML image copies the
packages only so its own `pytest` suite can run; serving a prediction never touches them.

An export is a directory with this shape:

```text
export/
  images/                 # annotated crops
  labels/                 # <crop>.txt, one file per crop
  panoramas/              # one file per source panorama the export contains
  classes.txt             # one stable detector class key per line
  provenance.csv          # crop,source_panorama
```

- `classes.txt` line order defines the YOLO class index. Keys are detector class keys
  that Laravel resolves through ML Class Mappings to Geometry Shapes; they are not
  Heritage Objects.
- Each label line is an object-level bounding box in normalized YOLO form:
  `class_index x_center y_center width height`. Empty label files are valid negative
  samples, but the export as a whole must contain at least one object box.
- Identical crop pixels under different names are rejected: duplicates are leakage
  waiting to be split across panoramas.
- `provenance.csv` must name every crop exactly once and must only name panoramas
  declared in the `panoramas/` directory. `crop` is the crop filename without its
  extension; a `source_panorama` is a panorama filename without its extension. Grouping
  is never inferred from crop filenames or directories. The panorama files themselves
  are not opened; identity is all the split needs.

Validate an export and write the normalized manifest:

```bash
cd services/ml
python -m dataset validate path/to/export --output path/to/dataset-manifest.json
```

A valid export exits `0` and writes deterministic JSON with the class catalog, panorama
groups, crops and object boxes, per-class distribution, counts, and a `sha256` input
digest. An invalid export exits `1`, prints every offending crop or label with the rule
it broke, and writes no manifest.

Split a validated export by source panorama:

```bash
python -m dataset split path/to/export \
  --manifest path/to/dataset-manifest.json
```

The split revalidates the export and refuses a manifest whose digest no longer matches,
so a dataset is never materialized from changed inputs. It writes:

```text
datasets/borobudur/
  images/{train,val,test}/
  labels/{train,val,test}/
  data.yaml
  split-manifest.json
```

`datasets/` is git-ignored, so binary data never enters the source tree or the container
image. The default output is `datasets/borobudur`; pass `--name <name>` to write
`datasets/<name>` instead, or `--output <dir>` for an explicit location. A non-empty
output directory is refused unless `--force` is given, and the command refuses to write
inside or over the export.

Whole panoramas are allocated, never individual crops, so no panorama can appear in more
than one split. Allocation is seeded (`--seed`, default `42`); the same manifest and seed
produce the same membership, and the seed orders candidates and breaks ties between
equally close allocations, so a different seed can produce a different valid split.
Target ratios are configurable with `--ratios TRAIN VAL TEST` (default `0.7 0.2 0.1`) and
must sum to `1`. Whole panorama groups are allocated by image count, so realized ratios
can deviate where grouping forces it; all three splits are filled when the export has at
least three source panoramas.

Images and labels are copied byte-for-byte; annotations are never rewritten. `data.yaml`
uses the class catalog as Ultralytics `names` and points at the materialized directory.
`split-manifest.json` records the seed, ratios, dataset digest, each split's panorama
groups, images, counts, per-class distribution, a digest of the split itself, and a
content digest of the copied image and label bytes.

## Training

Train a versioned detector from a materialized dataset, outside the runtime API:

```bash
cd services/ml
python -m training --dataset ../../datasets/borobudur \
  --model-version borobudur-detector-v1
```

This needs the opt-in Ultralytics runtime (`requirements-yolo.txt`) and the base
checkpoint (`artifacts/yolov8n.pt` by default, or `--base-checkpoint`). Before training
starts, the command verifies the split manifest, re-derives its digest, re-hashes the
materialized images and labels against the recorded content digest, refuses any source
panorama that spans splits, and checks that `data.yaml` still describes this dataset and
class catalog. `--epochs` (default `50`), `--seed` (default `42`), and `--image-size`
(default `640`) pin the run.

The command requires an explicit `--model-version` and writes into the ignored
`artifacts/` area:

```text
artifacts/<model-version>/
  best.pt
  run-record.json
```

A version that already has an artifact is refused unless `--force` is given. The run
record names the model version, base checkpoint and its checksum, seed, epochs, image
size, split seed and ratios, dataset, content and split digests, class catalog, and the
artifact path.

The real-training test skips unless both the Ultralytics runtime and the base checkpoint
are installed, and the orchestration tests substitute a trainer, so `pytest` runs without
either.

## Evaluation

Evaluate a versioned detector on the materialized test split, outside the runtime API:

```bash
cd services/ml
python -m evaluation --dataset ../../datasets/borobudur \
  --artifact ../../artifacts/geometry-yolo11s-v1/best.pt \
  --model-version geometry-yolo11s-v1
```

The run verifies the split manifest, content digest, `data.yaml`, and class catalog before
loading the model, and refuses a model whose class names do not match the dataset. It
defaults to the `test` split, a confidence floor of `0.25`, a matching IoU of `0.5`, a
`640` image size, and CPU inference; `--split`, `--confidence`, `--iou`, `--image-size`,
and `--device` change those inputs. Matching is class-agnostic and greedy by descending
confidence at or above the IoU threshold. A cross-class match is recorded in the confusion
matrix and counts as a false positive for the predicted class and a false negative for the
annotated class.

Unless `--output` names another path, the report lands in the ignored
`reports/<model-version>/evaluation-<split>.json`. It records the artifact checksum, the
dataset/content/split digests, the split and threshold configuration, runtime versions,
the split's class distribution, the confusion matrix, per-class precision/recall/F1, and
macro F1. The per-class metrics and the matrix are always reported together; a single
accuracy is never the output.

Evaluating a real artifact needs the opt-in Ultralytics runtime and a materialized
dataset. Orchestration and metric tests substitute a detector, so `pytest` runs without
either.

## Verify

```bash
docker compose config --quiet
docker compose exec -T api php artisan cache:clear
docker compose exec -T api php artisan test
docker compose exec -T ml pytest
curl --fail http://127.0.0.1:8000/api/v1/health
curl --fail http://127.0.0.1:8001/health
curl --fail http://127.0.0.1:9000/minio/health/live
```

With the real detector enabled, the ML suite also exercises the artifact itself: a
prediction over Laravel's largest accepted upload has to answer within
`ML_SERVICE_TIMEOUT`, and a corrupt artifact has to degrade instead of stopping the
service. Both tests skip where the runtime or the artifact is absent.

The Laravel integration test also sends a real viewport through the stacked endpoint
when the ML service reports the stock `yolov8n-coco-v1` detector. It asserts the COCO
class keys are persisted and returned unresolved, and that the learning session stays
in exploration. With the dummy detector, or a different model version, it skips.

Stop the services without deleting development data:

```bash
docker compose down
```
