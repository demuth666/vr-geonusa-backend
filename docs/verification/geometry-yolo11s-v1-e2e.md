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

The session stayed in `exploration`; its write token still matched, the first prediction
created no activity event, and the proof ultimately recorded seven successful inference
runs (the first, 19, is shown). The later UI navigation and material view created the
expected activity events. The run uses the version’s seeded class mappings, so the
response is not relying on a fake ML service.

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

No frontend application lives in this backend checkout. The student frontend is a
separate repository, and its UI was exercised end to end as described below.

## Frontend UI end-to-end

The student frontend at `C:\Users\Administrator\Projects\vr-geonusa-frontend` was
connected to the local stack (`VITE_API_MODE=real`, Vite proxy to Laravel on `:8000`).
The first real prediction exposed a contract drift:

- the backend had moved to `geometry_shape` + `heritage_mappings` per detection
  (contract v0.11.0),
- the frontend still read the old `heritage_object` + `geometry_mappings` fields
  (contract v0.10.0), so it dropped every real detection.

The frontend was fixed on branch `fix/backend-ml-contract` (commit `b3f8b03`): the copied
contract was refreshed, `BackendMlDetection` was updated, and `mapMlPrediction` now maps
the node-scoped `heritage_mappings` to the UI's detection view model. A regression test
uses the real geometry-detector response, including an unmapped shape that must not be
shown.

The resulting UI flow was run in headless Edge against the real Laravel and ML services:

```text
login (student@example.test)
→ active session 59 (exploration)
→ panorama node 274 (Stupa Induk)
→ Identifikasi
→ prediction overlay: Stupa, confidence 28%
→ Pelajari Bentuk
→ material overlay: "Dapat didekati sebagai setengah bola"
```

The page reported no console or page errors. The material overlay also showed backend
progress at 33%. Screenshot:

![Stupa identification and geometry material overlay](geometry-yolo11s-v1-ui.png)

Frontend checks after the fix:

```text
npm run typecheck   passed
npm run lint        passed
npm test            34 passed
npm run build       passed
```

Local setup used for the run, not committed to the backend repository:

- the bucket was empty, so the three panorama files already present in the frontend's
  `public/panorama/` were uploaded to MinIO under
  `panoramas/borobudur/{stupa-induk,pelataran-timur,pelataran-barat}.jpg`;
- the manually created development session 59 was given the published Learning Experience
  Revision 17 so the progress endpoint could calculate 33%.

Caveat: a separate run used the real WebGL canvas and produced a valid `201` prediction,
but the tested viewport angles yielded no mapped Stupa detection. The overlay and material
proof above therefore substituted a data URL of the same panorama for
`scene.canvas.toDataURL`. Login, session discovery, navigation, the Vite proxy, the
multipart prediction, the adapter mapping, and the material fetch were all real. On a real
device the student can aim the viewport at the object; this headless limitation is about
the test harness and model sensitivity, not the API wiring.

## Not proven here

- Per-class precision/recall/F1, macro F1, and the confusion matrix on the held-out test
  split. Those must come from the Phase 16 evaluation report; a single external smoke
  image cannot support an accuracy claim.
- The complete-labeling and dataset-split provenance for the Colab training run.

## Local cleanup

The proof created local development records: session 59, seven inference runs, three
activity events, and the session's revision-17 assignment. They can be deleted when the
dev database is reset; they are not seed data. The MinIO panorama objects and the
frontend-checkout changes are also local development state.
