#!/usr/bin/env python3
"""Chiffrement authentifie AES-GCM, en flux, sans afficher les secrets."""
import os
import sys
from pathlib import Path
from cryptography.hazmat.primitives.ciphers import Cipher, algorithms, modes

MAGIC = b"DJILALI-BACKUP-1\n"
action, key_path, output_path = sys.argv[1:]
key_file = Path(key_path)
if action == "encrypt" and not key_file.exists():
    key_file.write_bytes(os.urandom(32))
    key_file.chmod(0o600)
key = key_file.read_bytes()
if len(key) != 32:
    raise ValueError("Cle invalide")
if action == "encrypt":
    nonce = os.urandom(12)
    encryptor = Cipher(algorithms.AES(key), modes.GCM(nonce)).encryptor()
    with open(output_path, "xb") as output:
        output.write(MAGIC + nonce)
        while chunk := sys.stdin.buffer.read(1024 * 1024):
            output.write(encryptor.update(chunk))
        output.write(encryptor.finalize())
        output.write(encryptor.tag)
else:
    source_path = os.environ["DJILALI_BACKUP_ARCHIVE"]
    temporary = output_path + ".unverified"
    try:
        with open(source_path, "rb") as source:
            if source.read(len(MAGIC)) != MAGIC:
                raise ValueError("Archive inconnue")
            nonce = source.read(12)
            start = source.tell()
            source.seek(-16, 2)
            length = source.tell() - start
            tag = source.read(16)
            source.seek(start)
            decryptor = Cipher(algorithms.AES(key), modes.GCM(nonce, tag)).decryptor()
            with open(temporary, "xb") as output:
                while length:
                    chunk = source.read(min(length, 1024 * 1024))
                    output.write(decryptor.update(chunk))
                    length -= len(chunk)
                output.write(decryptor.finalize())
        os.replace(temporary, output_path)
    except BaseException:
        Path(temporary).unlink(missing_ok=True)
        raise
Path(output_path).chmod(0o600)
