"""olt-sidecar (v0.10.1 Outage Engine) — probe jaringan BACA-SAJA untuk
memastikan VLAN 9 TR-069 sebuah modem "up" dari sisi sidecar (yang punya
rute ke subnet manajemen lewat tunnel WireGuard), menggantikan ~400
login API router per siklus di evaluator lama.

BATAS KERAS (desain): HANYA ICMP echo (ping) dan TCP connect ke port
7547 (TR-069 CWMP). TIDAK PERNAH mengirim data aplikasi/HTTP, TIDAK
connection request, TIDAK menyentuh OLT. Setiap IP WAJIB berada di dalam
salah satu subnet manajemen yang dikirim pemanggil (BOSS) — IP di luar
itu DITOLAK sebelum satu paket pun dikirim (pengaman: sidecar tak bisa
dipakai memindai jaringan sembarangan).
"""
from __future__ import annotations

import ipaddress
import re
import socket
import subprocess
from concurrent.futures import ThreadPoolExecutor

_DEFAULT_TCP_PORT = 7547
_ICMP_COUNT = 2
_ICMP_TIMEOUT_S = 1
_TCP_TIMEOUT_S = 1
_MAX_WORKERS = 32

_RTT_RE = re.compile(r'time[=<]([\d.]+)\s*ms')


def _in_any_subnet(ip: str, networks: list[ipaddress.IPv4Network | ipaddress.IPv6Network]) -> bool:
    try:
        addr = ipaddress.ip_address(ip)
    except ValueError:
        return False
    return any(addr in net for net in networks)


def _icmp(ip: str) -> tuple[bool, float | None]:
    """ping -c2 -W1. Return (ok, rtt_ms). rtt dari paket pertama yang
    menjawab bila ada."""
    try:
        proc = subprocess.run(
            ['ping', '-c', str(_ICMP_COUNT), '-W', str(_ICMP_TIMEOUT_S), ip],
            capture_output=True, text=True,
            timeout=_ICMP_COUNT * (_ICMP_TIMEOUT_S + 1) + 2,
        )
    except (subprocess.TimeoutExpired, OSError):
        return False, None

    if proc.returncode != 0:
        return False, None

    match = _RTT_RE.search(proc.stdout)
    rtt = round(float(match.group(1)), 2) if match else None
    return True, rtt


def _tcp(ip: str, port: int) -> bool:
    """TCP connect ke `port` (port ConnectionRequestURL modem) — hanya
    handshake, langsung tutup. Tidak mengirim byte apa pun."""
    try:
        with socket.create_connection((ip, port), timeout=_TCP_TIMEOUT_S):
            return True
    except (OSError, socket.timeout, OverflowError):
        return False


def _probe_one(target: tuple[str, int]) -> dict:
    ip, port = target
    icmp_ok, rtt = _icmp(ip)
    tcp_ok = _tcp(ip, port)
    return {
        'icmp_ok': icmp_ok,
        'tcp_ok': tcp_ok,
        'rtt_ms': rtt,
        'port': port,
        'allowed': True,
    }


def _coerce_port(raw) -> int:
    try:
        p = int(raw)
    except (TypeError, ValueError):
        return _DEFAULT_TCP_PORT
    return p if 1 <= p <= 65535 else _DEFAULT_TCP_PORT


def probe(targets: list, subnets: list[str]) -> dict[str, dict]:
    """Probe paralel. `targets` = daftar {ip, port} (port = port
    ConnectionRequestURL modem; default 7547 bila kosong/invalid). Boleh
    juga string IP polos (port default). `subnets` = CIDR manajemen yang
    diizinkan; IP di luar semua subnet → {allowed: False} TANPA menyentuh
    jaringan.

    @return {ip: {icmp_ok, tcp_ok, rtt_ms, port, allowed}}
    """
    networks: list = []
    for cidr in subnets:
        try:
            networks.append(ipaddress.ip_network(cidr, strict=False))
        except ValueError:
            continue

    # Normalisasi + dedup per IP (port pertama untuk IP itu menang).
    norm: dict[str, int] = {}
    for t in targets:
        if isinstance(t, dict):
            ip = str(t.get('ip', ''))
            port = _coerce_port(t.get('port'))
        else:
            ip = str(t)
            port = _DEFAULT_TCP_PORT
        if ip != '' and ip not in norm:
            norm[ip] = port

    results: dict[str, dict] = {}
    allowed: list[tuple[str, int]] = []
    for ip, port in norm.items():
        if _in_any_subnet(ip, networks):
            allowed.append((ip, port))
        else:
            results[ip] = {'icmp_ok': False, 'tcp_ok': False, 'rtt_ms': None, 'port': port, 'allowed': False}

    if allowed:
        with ThreadPoolExecutor(max_workers=min(_MAX_WORKERS, len(allowed))) as pool:
            for target, res in zip(allowed, pool.map(_probe_one, allowed)):
                results[target[0]] = res

    return results
