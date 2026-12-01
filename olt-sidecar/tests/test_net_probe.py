"""Unit test net_probe — fokus validasi subnet (tidak menyentuh jaringan;
_probe_one di-monkeypatch supaya tak ada ping/TCP sungguhan)."""
from app import net_probe


def test_in_any_subnet_accepts_ip_inside_and_rejects_outside():
    nets = [net_probe.ipaddress.ip_network('10.1.0.0/20')]
    assert net_probe._in_any_subnet('10.1.1.88', nets) is True
    assert net_probe._in_any_subnet('10.1.15.254', nets) is True
    assert net_probe._in_any_subnet('192.168.1.1', nets) is False
    assert net_probe._in_any_subnet('bukan-ip', nets) is False


def test_probe_rejects_ip_outside_subnet_without_touching_network(monkeypatch):
    probed = []

    def _fake_probe_one(ip):
        probed.append(ip)
        return {'icmp_ok': True, 'tcp_ok': False, 'rtt_ms': 1.0, 'allowed': True}

    monkeypatch.setattr(net_probe, '_probe_one', _fake_probe_one)

    results = net_probe.probe(
        ips=['10.1.1.88', '8.8.8.8', '10.1.0.50'],
        subnets=['10.1.0.0/20'],
    )

    # IP di luar subnet ditolak tanpa pernah diprobe.
    assert results['8.8.8.8'] == {'icmp_ok': False, 'tcp_ok': False, 'rtt_ms': None, 'allowed': False}
    assert '8.8.8.8' not in probed
    # IP di dalam subnet diprobe.
    assert results['10.1.1.88']['allowed'] is True
    assert set(probed) == {'10.1.1.88', '10.1.0.50'}


def test_probe_with_no_valid_subnets_rejects_everything(monkeypatch):
    monkeypatch.setattr(net_probe, '_probe_one', lambda ip: (_ for _ in ()).throw(AssertionError('should not probe')))

    results = net_probe.probe(ips=['10.1.1.88'], subnets=['bukan-cidr'])

    assert results['10.1.1.88']['allowed'] is False
