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

_TCP_PORT = 7547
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


def _tcp(ip: str) -> bool:
    """TCP connect ke 7547 — hanya handshake, langsung tutup. Tidak
    mengirim byte apa pun."""
    try:
        with socket.create_connection((ip, _TCP_PORT), timeout=_TCP_TIMEOUT_S):
            return True
    except (OSError, socket.timeout):
        return False


def _probe_one(ip: str) -> dict:
    icmp_ok, rtt = _icmp(ip)
    tcp_ok = _tcp(ip)
    return {
        'icmp_ok': icmp_ok,
        'tcp_ok': tcp_ok,
        'rtt_ms': rtt,
        'allowed': True,
    }


def probe(ips: list[str], subnets: list[str]) -> dict[str, dict]:
    """Probe paralel. `subnets` = daftar CIDR manajemen yang diizinkan.
    IP di luar semua subnet → {allowed: False} TANPA menyentuh jaringan.

    @return {ip: {icmp_ok, tcp_ok, rtt_ms, allowed}}
    """
    networks: list = []
    for cidr in subnets:
        try:
            networks.append(ipaddress.ip_network(cidr, strict=False))
        except ValueError:
            continue

    # Dedup, pertahankan urutan.
    seen: dict[str, None] = {}
    for ip in ips:
        seen.setdefault(str(ip), None)
    unique_ips = list(seen.keys())

    allowed_ips = [ip for ip in unique_ips if _in_any_subnet(ip, networks)]
    rejected_ips = [ip for ip in unique_ips if ip not in allowed_ips]

    results: dict[str, dict] = {}
    for ip in rejected_ips:
        results[ip] = {'icmp_ok': False, 'tcp_ok': False, 'rtt_ms': None, 'allowed': False}

    if allowed_ips:
        with ThreadPoolExecutor(max_workers=min(_MAX_WORKERS, len(allowed_ips))) as pool:
            for ip, res in zip(allowed_ips, pool.map(_probe_one, allowed_ips)):
                results[ip] = res

    return results
