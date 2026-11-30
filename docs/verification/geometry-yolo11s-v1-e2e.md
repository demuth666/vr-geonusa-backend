# Geometry detector v1 — Laravel end-to-end proof

Date: 2026-11-30

This record proves the served `geometry-yolo11s-v1` detector works through the real
Laravel endpoint: the prediction is proxied, persisted, attributed to its model version,
and its class keys resolve to seeded Geometry Shapes. It is an integration proof, not an
accuracy evaluation.

## Model health

```json
{"data":{"status":"ok","detector":"yolo","model_version":"geometry-yolo11s-v1","reason":null}}
```

## Input

A 1280×960 photo of a cube sculpture was downloaded from Wikimedia Commons
(`File:Cube Sculpture.jpg`) and used only as a smoke input. The image is not committed.
The detector returned:

```json
[
  {"class": "prisma_segitiga", "confidence": 0.3700, "bounding_box": [0, 348, 55, 401]},
  {"class": "balok", "confidence": 0.3481, "bounding_box": [262, 202, 534, 352]}
]
```

## Request through Laravel

The request used a local development session in the exploration phase and the existing
`POST /api/v1/learning-sessions/{id}/ml-predictions` endpoint. The bearer token and session
write token are redacted here.

```text
session     59 (exploration)
node        273 (stupa-induk)
camera      yaw 12, pitch -5, fov 90
image       cube-sculpture.jpg
```

Response: `201 Created` with two resolved detections.

```json
{
  "data": {
    "model_version": "geometry-yolo11s-v1",
    "inference_ms": 1056,
    "total_latency_ms": 1429,
    "detections": [
      {
        "class": "prisma_segitiga",
        "confidence": 0.37,
        "bounding_box": [0, 348, 55, 401],
        "geometry_shape": {"slug": "prisma-segitiga", "name": "Prisma Segitiga"},
        "heritage_mappings": []
      },
      {
        "class": "balok",
        "confidence": 0.3481,
        "bounding_box": [262, 202, 534, 352],
        "geometry_shape": {"slug": "balok", "name": "Balok"},
        "heritage_mappings": []
      }
    ]
  }
}
```

`heritage_mappings` is empty because this panorama node has no authored heritage mapping
for these shapes; the geometry mapping is resolved, and no heritage object is fabricated.

## Persisted run

```json
{
  "id": 19,
  "status": "succeeded",
  "model_version": "geometry-yolo11s-v1",
  "learning_session_id": 59,
  "panorama_node_id": 273,
  "camera_yaw": 12,
  "camera_pitch": -5,
  "camera_fov": 90,
  "inference_ms": 1056,
  "total_latency_ms": 1429,
  "detections": [
    {"class": "prisma_segitiga", "confidence": 0.37, "bounding_box": [0, 348, 55, 401]},
    {"class": "balok", "confidence": 0.3481, "bounding_box": [262, 202, 534, 352]}
  ]
}
```

The session stayed in `exploration`; its write token still matched, no activity event was
created, and exactly one inference run was recorded for it. The run uses the version’s
seeded class mappings, so the response is not relying on a fake ML service.

## Not proven here

- Per-class precision/recall/F1, macro F1, and the confusion matrix on the held-out test
  split. Those must come from the Phase 16 evaluation report; a single external smoke
  image cannot support an accuracy claim.
- The complete-labeling and dataset-split provenance for the Colab training run.

## Local cleanup

The proof created local development records: session 59 and inference run 19. They can be
deleted when the dev database is reset; they are not seed data.
