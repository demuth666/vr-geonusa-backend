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
created, and the proof recorded two successful inference runs (19 and 20). The run uses
the version’s seeded class mappings, so the response is not relying on a fake ML service.

## Frontend readiness

A browser-style preflight from a different origin was accepted:

```text
OPTIONS /api/v1/learning-sessions/59/ml-predictions
Origin: http://localhost:5173
Access-Control-Request-Method: POST
Access-Control-Request-Headers: authorization,content-type,x-session-write-token

204 No Content
Access-Control-Allow-Origin: *
Access-Control-Allow-Methods: POST
Access-Control-Allow-Headers: authorization,content-type,x-session-write-token
```

The actual `POST` also returned `201` with `Access-Control-Allow-Origin: *`, so a browser
frontend on another local port can call Laravel directly. The OpenAPI contract already
requires the fields the frontend needs:

- `Authorization: Bearer <token>` from `POST /api/v1/auth/login`.
- `X-Session-Write-Token` from the active/created learning session.
- `multipart/form-data` with `image`, `panorama_node_id`, `camera_yaw`,
  `camera_pitch`, and `camera_fov`.
- A session in `exploration`; other phases answer `409`.
- Response detections carry `class`, `confidence`, `bounding_box`, `geometry_shape`, and
  `heritage_mappings`.

Frontend caveats:

- Send the Bearer token, not cookies. The default CORS policy is `*`; a credentialed
  request would be rejected by the browser.
- Do not call the ML service on port 8001 directly. The frontend calls Laravel only.
- `GET /api/v1/me/learning-sessions/active` issues a fresh write token and invalidates
  the previous one, so the frontend must keep the latest token and not refresh it while a
  prediction is in flight.
- The API accepts images up to 5 MB and 4096×4096; send a JPEG/PNG/WebP viewport.
- Predictions are not continuous real-time inference. Send on a user action, not every
  animation frame.
- Production should restrict the wildcard CORS origin and raise the preflight cache time;
  that belongs to Phase 17 hardening.

No frontend application exists in this checkout, so browser UI behavior itself has not
been exercised. The backend contract, CORS preflight, real prediction, persistence, and
mapping resolution have been.

## Not proven here

- Per-class precision/recall/F1, macro F1, and the confusion matrix on the held-out test
  split. Those must come from the Phase 16 evaluation report; a single external smoke
  image cannot support an accuracy claim.
- The complete-labeling and dataset-split provenance for the Colab training run.

## Local cleanup

The proof created local development records: session 59 and inference runs 19 and 20.
They can be deleted when the dev database is reset; they are not seed data.
