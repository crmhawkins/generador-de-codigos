import time
import hmac
import hashlib
import json
import binascii
import requests
from Crypto.Cipher import AES
from Crypto.Util.Padding import pad
import getpass

BASE_URL = "https://openapi.tuyaeu.com"  # EU


# ---------- TUYA SIGNING ----------
def sign_headers(
    access_id: str,
    access_secret: bytes,
    method: str,
    path: str,
    body: str = "",
    access_token: str | None = None
):
    """
    Firma Tuya OpenAPI (v1.0) compatible con tus endpoints:
      - token
      - password-ticket
      - temp-password (create)
    Importante: si hay access_token, va dentro del string firmado.
    """
    t = str(int(time.time() * 1000))
    body = body or ""
    content_hash = hashlib.sha256(body.encode("utf-8")).hexdigest()
    string_to_sign = "\n".join([method.upper(), content_hash, "", path])

    token_part = access_token or ""
    sign_payload = (access_id + token_part + t + string_to_sign).encode("utf-8")

    sign = hmac.new(access_secret, sign_payload, hashlib.sha256).hexdigest().upper()

    headers = {
        "client_id": access_id,
        "sign": sign,
        "t": t,
        "sign_method": "HMAC-SHA256",
        "Content-Type": "application/json",
    }
    if access_token:
        headers["access_token"] = access_token
    return headers


def tuya_login(access_id: str, access_secret: bytes) -> str:
    path = "/v1.0/token?grant_type=1"
    headers = sign_headers(access_id, access_secret, "GET", path, body="", access_token=None)

    r = requests.get(BASE_URL + path, headers=headers, timeout=20)
    print("\n=== LOGIN RAW ===")
    print(r.text)

    data = r.json()
    if not data.get("success"):
        raise RuntimeError(f"Login error: {data}")
    return data["result"]["access_token"]


def get_ticket(access_id: str, access_secret: bytes, device_id: str, access_token: str):
    path = f"/v1.0/devices/{device_id}/door-lock/password-ticket"
    headers = sign_headers(access_id, access_secret, "POST", path, body="", access_token=access_token)

    r = requests.post(BASE_URL + path, headers=headers, timeout=20)
    print("\n=== TICKET RAW ===")
    print(r.text)

    data = r.json()
    if not data.get("success"):
        raise RuntimeError(f"Ticket error: {data}")
    return data["result"]["ticket_id"], data["result"]["ticket_key"], data["result"].get("expire_time")


# ---------- PIN ENCRYPTION ----------
def encrypt_pin(access_secret: bytes, ticket_key_hex: str, pin_plain: str) -> str:
    """
    Derivación correcta para muchos locks Tuya:
      1) derived = AES-ECB(access_secret, ticket_key_bytes)
      2) key16 = derived[:16]
      3) password_hex = AES-ECB(key16, PKCS7(pin_plain))
    """
    ticket_bytes = binascii.unhexlify(ticket_key_hex)

    if len(access_secret) not in (16, 24, 32):
        raise ValueError(
            f"ACCESS_SECRET inválido para AES-ECB: {len(access_secret)} bytes.\n"
            f"Si tu secret es HEX (32/48/64 chars), NO lo .encode(); usa bytes.fromhex()."
        )

    cipher1 = AES.new(access_secret, AES.MODE_ECB)
    derived = cipher1.decrypt(ticket_bytes)
    key16 = derived[:16]

    cipher2 = AES.new(key16, AES.MODE_ECB)
    ct = cipher2.encrypt(pad(pin_plain.encode("utf-8"), AES.block_size))
    return binascii.hexlify(ct).decode("utf-8").upper()


# ---------- CREATE TEMP PASSWORD ----------
def create_temp_password(
    access_id: str,
    access_secret: bytes,
    device_id: str,
    access_token: str,
    name: str,
    password_hex: str,
    ticket_id: str,
    effective_time_s: int,
    invalid_time_s: int
):
    payload = {
        "name": name,
        "password": password_hex,
        "password_type": "ticket",
        "ticket_id": ticket_id,
        "effective_time": int(effective_time_s),
        "invalid_time": int(invalid_time_s),
    }
    body = json.dumps(payload, separators=(",", ":"), ensure_ascii=False)
    
    print("\n=== BODY JSON EXACTO ===")
    print(body)
    print(f"\n=== BODY LENGTH === {len(body)}")

    path = f"/v1.0/devices/{device_id}/door-lock/temp-password"
    headers = sign_headers(access_id, access_secret, "POST", path, body=body, access_token=access_token)
    
    print("\n=== HEADERS ===")
    print(json.dumps(headers, indent=2))

    r = requests.post(BASE_URL + path, headers=headers, data=body, timeout=20)
    print("\n=== CREATE RAW ===")
    print(r.text)

    data = r.json()
    if not data.get("success"):
        raise RuntimeError(f"Create temp password error: {data}")

    # en v1.0 a veces viene como result.password_id o result.id según variante
    result = data.get("result") or {}
    return result.get("password_id") or result.get("id") or result


# ---------- MAIN ----------
if __name__ == "__main__":
    print("\n=== TUYA X7 · CREAR PIN TEMPORAL (v1.0) ===\n")

    ACCESS_ID = input("Access ID: ").strip()

    sec_txt = getpass.getpass("Access Secret (no se mostrará): ").strip()
    ACCESS_SECRET = sec_txt.encode("utf-8")


    DEVICE_ID = input("Device ID: ").strip()

    PIN = getpass.getpass("PIN (7 dígitos): ").strip()
    if not (PIN.isdigit() and len(PIN) == 7):
        raise SystemExit("ERROR: la X7 requiere PIN numérico de 7 dígitos.")

    minutes = int(input("Duración (minutos): ").strip())

    now = int(time.time())
    effective = now + 60              # empieza en 1 minuto (mejor que 'now')
    invalid = effective + minutes * 60

    token = tuya_login(ACCESS_ID, ACCESS_SECRET)
    ticket_id, ticket_key, exp = get_ticket(ACCESS_ID, ACCESS_SECRET, DEVICE_ID, token)

    print("\n✅ TICKET OK")
    print("ticket_id   :", ticket_id)
    print("expire_time :", exp)
    # ticket_key lo tienes en el log del script si lo necesitas

    password_hex = encrypt_pin(ACCESS_SECRET, ticket_key, PIN)
    print("\n✅ PASSWORD_HEX (para crear):", password_hex)

    password_id = create_temp_password(
        ACCESS_ID, ACCESS_SECRET, DEVICE_ID, token,
        name="PIN_TEST_OK",
        password_hex=password_hex,
        ticket_id=ticket_id,
        effective_time_s=effective,
        invalid_time_s=invalid
    )

    print(f"\n✅ PIN CREADO. password_id = {password_id}\n")