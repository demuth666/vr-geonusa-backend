# Geometry detector v1 serving

Date: 2026-11-30

## Artifact

The completed geometry checkpoint was promoted from the loose `artifacts/best.pt` to a
versioned artifact directory:

```text
artifacts/geometry-yolo11s-v1/
  best.pt
  training-provenance.json
```

`artifacts/` is git-ignored, so the checkpoint and its provenance stay local. The
checkpoint was trained outside this repository in Google Colab; its provenance records
the training arguments, class catalog, artifact checksum, and the metrics stored by the
checkpoint itself.

```text
sha256  eef41dce18d60f92304218561321ee791f690ce0300fac675eed664dff5f581c
bytes   19186394
classes balok, bola, kerucut, kubus, limas_segiempat, prisma_segitiga, setengah_bola, tabung
```

The checkpoint reports precision 0.35254, recall 0.49243, mAP50 0.33958, and
mAP50-95 0.20096. These are training-time validation metrics, not an independent test
evaluation.

## Service health

`.env` now points the ML service at the new artifact and names its version:

```dotenv
ML_MODEL_PATH=/app/artifacts/geometry-yolo11s-v1/best.pt
ML_MODEL_VERSION=geometry-yolo11s-v1
```

After recreating the ML container:

```json
{"data":{"status":"ok","detector":"yolo","model_version":"geometry-yolo11s-v1","reason":null}}
```

A direct `POST /v1/predict` with the existing real-detector fixture returned `200` with
`model_version: "geometry-yolo11s-v1"` and no detections. The fixture contains no
geometry object, so this proves the contract and version attribution, not accuracy.

## Class mappings

`GeometryDetectorSeeder` now seeds `geometry-yolo11s-v1`. Running it created the version
and the eight class mappings:

```text
balok => balok
bola => bola
kerucut => kerucut
kubus => kubus
limas_segiempat => limas-segiempat
prisma_segitiga => prisma-segitiga
setengah_bola => setengah-bola
tabung => tabung
```

The previous `geometry-yolo11s-v0-partial` version and its mappings were left in place,
so historical inference runs keep their attribution.

## Verification

```bash
docker compose exec -T api php artisan test
# 137 passed, 1 skipped (1269 assertions)

docker compose exec -T api ./vendor/bin/pint --test
# PASS 229 files
```

The skipped test is the stock-COCO-only real-detector test in `MlServiceIntegrationTest`;
it skips because the served model version is now the geometry detector, not
`yolov8n-coco-v1`.

## Not yet proven

- Independent evaluation on the held-out test split. This is Phase 16 work and requires
  the test split, which is not present locally.
- The complete-labeling claim is author-reported; no reviewed export digest or split
  membership is recorded in the provenance yet.
