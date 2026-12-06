# syntax=docker/dockerfile:1.7

FROM python:3.12.9-slim-bookworm AS builder

ENV PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1 \
    PIP_DISABLE_PIP_VERSION_CHECK=1

WORKDIR /build

RUN python -m venv /opt/venv
ENV PATH="/opt/venv/bin:${PATH}"

COPY services/ml/requirements.txt services/ml/requirements-yolo.txt ./

ARG INSTALL_YOLO=true
RUN --mount=type=cache,target=/root/.cache/pip \
    pip install -r requirements.txt \
    && if [ "${INSTALL_YOLO}" = "true" ]; then \
        pip install --index-url https://download.pytorch.org/whl/cpu torch torchvision \
        && pip install -r requirements-yolo.txt; \
    fi

FROM python:3.12.9-slim-bookworm AS runtime

ENV PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1 \
    PATH="/opt/venv/bin:${PATH}" \
    HOME="/home/app" \
    YOLO_CONFIG_DIR="/home/app/.config/Ultralytics"

ARG INSTALL_YOLO=true
RUN if [ "${INSTALL_YOLO}" = "true" ]; then \
        apt-get update \
        && apt-get install --no-install-recommends -y libgl1 libglib2.0-0 libxcb1 \
        && rm -rf /var/lib/apt/lists/*; \
    fi

WORKDIR /app

COPY --from=builder /opt/venv /opt/venv
COPY services/ml/app ./app
COPY services/ml/preprocessing ./preprocessing

RUN useradd --create-home --uid 10001 app \
    && mkdir -p /home/app/.config/Ultralytics /app/artifacts \
    && chown -R app:app /app /home/app

USER app

EXPOSE 8001

HEALTHCHECK --interval=10s --timeout=3s --start-period=30s --retries=5 \
    CMD python -c "import urllib.request; urllib.request.urlopen('http://127.0.0.1:8001/health', timeout=2)"

CMD ["uvicorn", "app.main:create_app", "--factory", "--host=0.0.0.0", "--port=8001"]
