"""Servidor temporal para inspeccionar ATTPHOTO y validar un rostro con OpenCV."""

from __future__ import annotations

import argparse
import base64
import binascii
import json
import os
import sqlite3
import sys
from datetime import datetime, timezone
from pathlib import Path
from typing import Any

import cv2
import numpy as np
from flask import Flask, Response, jsonify, request


IS_FROZEN = bool(getattr(sys, "frozen", False))
ROOT = Path(__file__).resolve().parents[1]
RESOURCE_DIR = Path(getattr(sys, "_MEIPASS", ROOT))
PRIVATE_DIR = (
    Path(
        os.getenv(
            "ADMS_FACE_DATA_DIR",
            str(Path(os.getenv("PROGRAMDATA", Path.home())) / "AdmsFaceServer" / "data"),
        )
    )
    if IS_FROZEN
    else ROOT / "storage" / "app" / "private" / "adms-face-poc"
)
DATABASE_PATH = PRIVATE_DIR / "adms-face-poc.sqlite"
MODEL_DIR = RESOURCE_DIR / "models" if IS_FROZEN else PRIVATE_DIR
DETECTOR_PATH = MODEL_DIR / "face_detection_yunet.onnx"
RECOGNIZER_PATH = MODEL_DIR / "face_recognition_sface.onnx"
CAPTURE_DIR = PRIVATE_DIR / "captures"
REFERENCE_DIR = PRIVATE_DIR / "references"
DEFAULT_THRESHOLD = 0.363

app = Flask(__name__)
detector: Any = None
recognizer: Any = None


def database() -> sqlite3.Connection:
    connection = sqlite3.connect(DATABASE_PATH)
    connection.row_factory = sqlite3.Row

    return connection


def initialize() -> None:
    global detector, recognizer

    PRIVATE_DIR.mkdir(parents=True, exist_ok=True)
    CAPTURE_DIR.mkdir(parents=True, exist_ok=True)
    REFERENCE_DIR.mkdir(parents=True, exist_ok=True)

    missing_models = [path for path in (DETECTOR_PATH, RECOGNIZER_PATH) if not path.exists()]
    if missing_models:
        names = ", ".join(path.name for path in missing_models)
        raise RuntimeError(f"Faltan los modelos OpenCV: {names}")

    detector = cv2.FaceDetectorYN.create(
        str(DETECTOR_PATH),
        "",
        (320, 320),
        score_threshold=0.6,
        nms_threshold=0.3,
        top_k=50,
    )
    recognizer = cv2.FaceRecognizerSF.create(str(RECOGNIZER_PATH), "")

    with database() as connection:
        connection.executescript(
            """
            CREATE TABLE IF NOT EXISTS face_references (
                pin TEXT PRIMARY KEY,
                photo_path TEXT NOT NULL,
                feature BLOB NOT NULL,
                created_at TEXT NOT NULL
            );

            CREATE TABLE IF NOT EXISTS events (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                serial_number TEXT,
                pin TEXT,
                table_name TEXT NOT NULL,
                photo_path TEXT,
                similarity REAL,
                matched INTEGER,
                status TEXT NOT NULL,
                details TEXT,
                created_at TEXT NOT NULL
            );
            """
        )


def now_iso() -> str:
    return datetime.now(timezone.utc).isoformat()


def decode_image(content: bytes) -> np.ndarray[Any, Any]:
    image = cv2.imdecode(np.frombuffer(content, dtype=np.uint8), cv2.IMREAD_COLOR)
    if image is None:
        raise ValueError("El contenido recibido no es una imagen JPEG/PNG válida.")

    return image


def facial_feature(content: bytes) -> np.ndarray[Any, Any]:
    image = decode_image(content)
    height, width = image.shape[:2]
    maximum_dimension = max(height, width)
    if maximum_dimension > 800:
        scale = 800 / maximum_dimension
        image = cv2.resize(image, (round(width * scale), round(height * scale)))
        height, width = image.shape[:2]

    detector.setInputSize((width, height))
    _, faces = detector.detect(image)

    if faces is None or len(faces) == 0:
        raise ValueError("No se detectó ningún rostro.")
    if len(faces) > 1:
        raise ValueError("Se detectó más de un rostro.")

    aligned_face = recognizer.alignCrop(image, faces[0])

    return recognizer.feature(aligned_face)


def request_pin() -> str:
    candidates = (
        request.args.get("PIN"),
        request.args.get("pin"),
        request.args.get("UserID"),
        request.form.get("PIN"),
        request.form.get("pin"),
        request.form.get("UserID"),
        request.headers.get("X-Employee-Pin"),
    )

    return next((str(value).strip() for value in candidates if value and str(value).strip()), "")


def request_photo() -> bytes:
    for uploaded_file in request.files.values():
        content = uploaded_file.read()
        if content:
            return content

    for field in ("photo", "Photo", "image", "Image", "snapshot", "Content"):
        value = request.form.get(field)
        if not value:
            continue
        encoded = value.split(",", 1)[-1] if value.startswith("data:image/") else value
        try:
            return base64.b64decode(encoded, validate=True)
        except (binascii.Error, ValueError):
            continue

    content = request.get_data()
    jpeg_start = content.find(b"\xff\xd8\xff")
    png_start = content.find(b"\x89PNG\r\n\x1a\n")
    starts = [position for position in (jpeg_start, png_start) if position >= 0]
    if starts:
        return content[min(starts):]

    raise ValueError("No se encontró una foto en multipart, base64 ni cuerpo binario.")


def save_event(**values: Any) -> int:
    columns = [
        "serial_number", "pin", "table_name", "photo_path", "similarity",
        "matched", "status", "details", "created_at",
    ]
    payload = {column: values.get(column) for column in columns}
    payload["created_at"] = now_iso()

    with database() as connection:
        cursor = connection.execute(
            f"INSERT INTO events ({', '.join(columns)}) VALUES ({', '.join('?' for _ in columns)})",
            tuple(payload[column] for column in columns),
        )

        return int(cursor.lastrowid)


@app.get("/health")
def health() -> Response:
    with database() as connection:
        reference_count = connection.execute("SELECT COUNT(*) FROM face_references").fetchone()[0]

    return jsonify({"ok": True, "references": reference_count})


@app.post("/reference")
def store_reference() -> tuple[Response, int] | Response:
    pin = request_pin()
    if not pin:
        return jsonify({"ok": False, "error": "Falta PIN."}), 422

    try:
        content = request_photo()
        feature = facial_feature(content)
    except ValueError as error:
        return jsonify({"ok": False, "error": str(error)}), 422

    photo_path = REFERENCE_DIR / f"{pin}.jpg"
    photo_path.write_bytes(content)

    with database() as connection:
        connection.execute(
            """
            INSERT INTO face_references (pin, photo_path, feature, created_at)
            VALUES (?, ?, ?, ?)
            ON CONFLICT(pin) DO UPDATE SET
                photo_path = excluded.photo_path,
                feature = excluded.feature,
                created_at = excluded.created_at
            """,
            (pin, str(photo_path), feature.astype(np.float32).tobytes(), now_iso()),
        )

    return jsonify({"ok": True, "pin": pin})


@app.route("/iclock/cdata", methods=["GET", "POST"])
def cdata() -> Response:
    serial_number = request.args.get("SN", "").strip()

    if request.method == "GET":
        return Response(
            "\n".join([
                f"GET OPTION FROM: {serial_number}",
                "ATTLOGStamp=0",
                "OPERLOGStamp=0",
                "ATTPHOTOStamp=0",
                "ErrorDelay=30",
                "Delay=10",
                "TransInterval=1",
                "Realtime=1",
                "Encrypt=0",
                "",
            ]),
            content_type="text/plain; charset=utf-8",
        )

    table_name = request.args.get("table", "ATTLOG").upper()
    if table_name != "ATTPHOTO":
        save_event(
            serial_number=serial_number,
            pin=request_pin() or None,
            table_name=table_name,
            status="received",
            details=request.get_data(as_text=True)[:4000],
        )

        return Response("OK: 1\n", content_type="text/plain; charset=utf-8")

    pin = request_pin()
    try:
        content = request_photo()
    except ValueError as error:
        save_event(
            serial_number=serial_number,
            pin=pin or None,
            table_name=table_name,
            status="invalid_photo",
            details=str(error),
        )

        return Response("OK: 0\n", content_type="text/plain; charset=utf-8")

    filename = f"{datetime.now().strftime('%Y%m%d-%H%M%S-%f')}-{pin or 'unknown'}.jpg"
    photo_path = CAPTURE_DIR / filename
    photo_path.write_bytes(content)

    with database() as connection:
        reference = connection.execute(
            "SELECT feature FROM face_references WHERE pin = ?",
            (pin,),
        ).fetchone()

    if not pin or reference is None:
        save_event(
            serial_number=serial_number,
            pin=pin or None,
            table_name=table_name,
            photo_path=str(photo_path),
            status="missing_reference",
            details="No se recibió PIN o no existe una referencia para ese PIN.",
        )

        return Response("OK: 1\n", content_type="text/plain; charset=utf-8")

    try:
        probe_feature = facial_feature(content)
        reference_feature = np.frombuffer(reference["feature"], dtype=np.float32).reshape(1, -1)
        similarity = float(recognizer.match(reference_feature, probe_feature, cv2.FaceRecognizerSF_FR_COSINE))
        threshold = float(os.getenv("ADMS_FACE_THRESHOLD", str(DEFAULT_THRESHOLD)))
        matched = similarity >= threshold
        status = "matched" if matched else "not_matched"
        details = json.dumps({"threshold": threshold})
    except ValueError as error:
        similarity = None
        matched = False
        status = "face_error"
        details = str(error)

    event_id = save_event(
        serial_number=serial_number,
        pin=pin,
        table_name=table_name,
        photo_path=str(photo_path),
        similarity=similarity,
        matched=int(matched),
        status=status,
        details=details,
    )
    print(f"ATTPHOTO evento={event_id} pin={pin} estado={status} similitud={similarity}", flush=True)

    return Response("OK: 1\n", content_type="text/plain; charset=utf-8")


@app.route("/iclock/registry", methods=["GET", "POST"])
def registry() -> Response:
    return Response("OK\n", content_type="text/plain; charset=utf-8")


@app.get("/iclock/getrequest")
def getrequest() -> Response:
    return Response("OK\n", content_type="text/plain; charset=utf-8")


@app.post("/iclock/devicecmd")
def devicecmd() -> Response:
    return Response("OK\n", content_type="text/plain; charset=utf-8")


@app.get("/events")
def events() -> Response:
    with database() as connection:
        rows = connection.execute("SELECT * FROM events ORDER BY id DESC LIMIT 100").fetchall()

    return jsonify([dict(row) for row in rows])


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--host", default="0.0.0.0")
    parser.add_argument("--port", default=2081, type=int)
    arguments = parser.parse_args()
    initialize()
    app.run(host=arguments.host, port=arguments.port, debug=False)


if __name__ == "__main__":
    main()
