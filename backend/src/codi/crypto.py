"""Cifrado de secretos con KMS, atado al comercio mediante EncryptionContext."""
import base64


def encrypt(kms, key_id: str, plaintext: str, context: dict) -> str:
    out = kms.encrypt(KeyId=key_id, Plaintext=plaintext.encode(), EncryptionContext=context)
    return base64.b64encode(out["CiphertextBlob"]).decode()


def decrypt(kms, blob: str, context: dict) -> str:
    out = kms.decrypt(CiphertextBlob=base64.b64decode(blob), EncryptionContext=context)
    return out["Plaintext"].decode()
