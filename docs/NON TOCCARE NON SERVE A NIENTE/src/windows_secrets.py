from __future__ import annotations

import base64
import ctypes
from ctypes import wintypes


class _DataBlob(ctypes.Structure):
    _fields_ = [("cbData", wintypes.DWORD), ("pbData", ctypes.POINTER(ctypes.c_byte))]


def _blob(value: bytes) -> tuple[_DataBlob, ctypes.Array[ctypes.c_char]]:
    buffer = ctypes.create_string_buffer(value)
    return _DataBlob(len(value), ctypes.cast(buffer, ctypes.POINTER(ctypes.c_byte))), buffer


def protect_machine_secret(value: str) -> str:
    raw = value.encode("utf-8")
    input_blob, input_buffer = _blob(raw)
    output_blob = _DataBlob()
    cryptprotect_local_machine = 0x4
    success = ctypes.windll.crypt32.CryptProtectData(
        ctypes.byref(input_blob),
        "WiFire Agent",
        None,
        None,
        None,
        cryptprotect_local_machine,
        ctypes.byref(output_blob),
    )
    del input_buffer
    if not success:
        raise ctypes.WinError()
    try:
        protected = ctypes.string_at(output_blob.pbData, output_blob.cbData)
        return base64.b64encode(protected).decode("ascii")
    finally:
        ctypes.windll.kernel32.LocalFree(output_blob.pbData)


def unprotect_machine_secret(value: str) -> str:
    protected = base64.b64decode(value, validate=True)
    input_blob, input_buffer = _blob(protected)
    output_blob = _DataBlob()
    success = ctypes.windll.crypt32.CryptUnprotectData(
        ctypes.byref(input_blob),
        None,
        None,
        None,
        None,
        0,
        ctypes.byref(output_blob),
    )
    del input_buffer
    if not success:
        raise ctypes.WinError()
    try:
        return ctypes.string_at(output_blob.pbData, output_blob.cbData).decode("utf-8")
    finally:
        ctypes.windll.kernel32.LocalFree(output_blob.pbData)
