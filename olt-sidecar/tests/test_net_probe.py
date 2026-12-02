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

    def _fake_probe_one(target):
        probed.append(target)
        return {'icmp_ok': True, 'tcp_ok': False, 'rtt_ms': 1.0, 'port': target[1], 'allowed': True}

    monkeypatch.setattr(net_probe, '_probe_one', _fake_probe_one)

    results = net_probe.probe(
        targets=[
            {'ip': '10.1.1.88', 'port': 58000},
            {'ip': '8.8.8.8', 'port': 58000},
            {'ip': '10.1.0.50', 'port': 7547},
        ],
        subnets=['10.1.0.0/20'],
    )

    # IP di luar subnet ditolak tanpa pernah diprobe.
    assert results['8.8.8.8'] == {'icmp_ok': False, 'tcp_ok': False, 'rtt_ms': None, 'port': 58000, 'allowed': False}
    assert ('8.8.8.8', 58000) not in probed
    # IP di dalam subnet diprobe, dengan port CRU-nya.
    assert results['10.1.1.88']['allowed'] is True
    assert ('10.1.1.88', 58000) in probed
    assert ('10.1.0.50', 7547) in probed


def test_probe_defaults_port_7547_for_plain_ip_or_missing_port(monkeypatch):
    seen = {}

    def _fake_probe_one(target):
        seen[target[0]] = target[1]
        return {'icmp_ok': False, 'tcp_ok': False, 'rtt_ms': None, 'port': target[1], 'allowed': True}

    monkeypatch.setattr(net_probe, '_probe_one', _fake_probe_one)

    net_probe.probe(
        targets=['10.1.0.50', {'ip': '10.1.0.51'}, {'ip': '10.1.0.52', 'port': 'bogus'}],
        subnets=['10.1.0.0/20'],
    )

    assert seen == {'10.1.0.50': 7547, '10.1.0.51': 7547, '10.1.0.52': 7547}


def test_probe_with_no_valid_subnets_rejects_everything(monkeypatch):
    monkeypatch.setattr(net_probe, '_probe_one', lambda t: (_ for _ in ()).throw(AssertionError('should not probe')))

    results = net_probe.probe(targets=[{'ip': '10.1.1.88', 'port': 58000}], subnets=['bukan-cidr'])

    assert results['10.1.1.88']['allowed'] is False
