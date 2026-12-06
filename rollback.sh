#!/usr/bin/env bash
set -euo pipefail

COMPOSE_FILE="${COMPOSE_FILE:-docker-compose.prod.yml}"
HISTORY_FILE=".deploy-history"

usage() {
  cat <<'EOF'
Pemakaian:
  ./rollback.sh <commit-sha>           Rollback service api ke tag commit SHA tertentu
  ./rollback.sh --ml <commit-sha>      Rollback service ml ke tag commit SHA tertentu
  ./rollback.sh --all <commit-sha>     Rollback service api dan ml sekaligus
  ./rollback.sh --list                 Tampilkan riwayat tag yang pernah di-deploy
EOF
}

wait_healthy() {
  local service="$1"
  local timeout="${2:-120}"
  local elapsed=0
  local cid=""
  local state=""
  local status=""

  cid=$(docker compose -f "${COMPOSE_FILE}" ps -q "${service}")
  if [ -z "${cid}" ]; then
    echo "ERROR: Container '${service}' tidak ditemukan." >&2
    exit 1
  fi

  echo "Menunggu healthcheck '${service}' (timeout ${timeout}s)..."
  while [ "${elapsed}" -lt "${timeout}" ]; do
    state=$(docker inspect --format '{{.State.Status}}' "${cid}")
    status=$(docker inspect --format '{{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}}' "${cid}")

    if [ "${status}" = "healthy" ]; then
      echo "OK: Service '${service}' sehat setelah rollback (${elapsed}s)."
      return 0
    fi

    if [ "${state}" = "exited" ] || [ "${state}" = "dead" ] || [ "${status}" = "unhealthy" ]; then
      echo "ERROR: Service '${service}' tidak sehat (state=${state}, health=${status})." >&2
      docker inspect --format '{{json .State.Health}}' "${cid}" >&2 || true
      echo "" >&2
      docker compose -f "${COMPOSE_FILE}" logs --tail=80 "${service}" >&2 || true
      exit 1
    fi

    sleep 3
    elapsed=$((elapsed + 3))
  done

  echo "ERROR: Timeout menunggu '${service}' sehat (state=${state}, health=${status})." >&2
  docker compose -f "${COMPOSE_FILE}" logs --tail=80 "${service}" >&2 || true
  exit 1
}

if [ $# -eq 0 ]; then
  usage
  exit 1
fi

MODE="api"
TARGET_TAG=""

case "$1" in
  --list|-l)
    if [ -f "${HISTORY_FILE}" ]; then
      echo "Riwayat deploy terakhir:"
      cat "${HISTORY_FILE}"
    else
      echo "Belum ada riwayat deploy (${HISTORY_FILE})."
    fi
    exit 0
    ;;
  --ml)
    MODE="ml"
    TARGET_TAG="${2:-}"
    ;;
  --all)
    MODE="all"
    TARGET_TAG="${2:-}"
    ;;
  -h|--help)
    usage
    exit 0
    ;;
  *)
    TARGET_TAG="$1"
    ;;
esac

if [ -z "${TARGET_TAG}" ]; then
  echo "ERROR: Commit SHA / tag target harus diisi." >&2
  usage
  exit 1
fi

if [ ! -f "${COMPOSE_FILE}" ]; then
  echo "ERROR: File ${COMPOSE_FILE} tidak ditemukan di direktori $(pwd)." >&2
  exit 1
fi

case "${MODE}" in
  api)
    echo "Rollback service api ke tag: ${TARGET_TAG}"
    TAG="${TARGET_TAG}" docker compose -f "${COMPOSE_FILE}" pull api
    TAG="${TARGET_TAG}" docker compose -f "${COMPOSE_FILE}" up -d --no-deps api
    wait_healthy api 120
    printf '%s rollback-api=%s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "${TARGET_TAG}" >> "${HISTORY_FILE}"
    ;;
  ml)
    echo "Rollback service ml ke tag: ${TARGET_TAG}"
    ML_TAG="${TARGET_TAG}" docker compose -f "${COMPOSE_FILE}" pull ml
    ML_TAG="${TARGET_TAG}" docker compose -f "${COMPOSE_FILE}" up -d --no-deps ml
    wait_healthy ml 150
    printf '%s rollback-ml=%s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "${TARGET_TAG}" >> "${HISTORY_FILE}"
    ;;
  all)
    echo "Rollback service api dan ml ke tag: ${TARGET_TAG}"
    TAG="${TARGET_TAG}" ML_TAG="${TARGET_TAG}" docker compose -f "${COMPOSE_FILE}" pull api ml
    TAG="${TARGET_TAG}" ML_TAG="${TARGET_TAG}" docker compose -f "${COMPOSE_FILE}" up -d --no-deps api ml
    wait_healthy api 120
    wait_healthy ml 150
    printf '%s rollback-all=%s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "${TARGET_TAG}" >> "${HISTORY_FILE}"
    ;;
esac

echo "Rollback selesai."
