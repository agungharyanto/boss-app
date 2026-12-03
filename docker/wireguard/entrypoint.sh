#!/bin/bash
set -euo pipefail

WG_DIR=/etc/wireguard
PEERS_DIR="$WG_DIR/peers"
ADDRESSES_DIR="$WG_DIR/addresses"
# v0.10.1 PRASYARAT INFRA (B) — per-NAS management-subnet fragments written
# by App\Console\Commands\VpnSyncRouteFragments (boss-app side,
# /vpn-wg-data/mgmt). One file per NAS that owns a management subnet, each
# line "<subnet> <role> <gateway_ip>" (role tr069|olt). The reconcile loop
# below installs the per-NAS reverse route + SNAT (--to-source the OWNING
# NAS's own /30 gateway) + FORWARD accepts from these — replacing the old
# single-global TR069_MANAGEMENT_SUBNET/OLT_MANAGEMENT_SUBNET/
# WG_NAS_GATEWAY_IP env blocks, which could only ever describe ONE NAS.
MGMT_DIR="$WG_DIR/mgmt"
# A custom `ip route ... proto` tag so the reconcile loop can sweep its OWN
# management routes (dev wg0) without touching the kernel-added connected
# route for each /30 address, or any unrelated route.
MGMT_ROUTE_PROTO=177

: "${WG_LISTEN_PORT:?WG_LISTEN_PORT must be set}"
: "${WG_SUBNET_CIDR:?WG_SUBNET_CIDR must be set}"                  # e.g. 172.23.195.0/24
: "${FREERADIUS_INTERNAL_IP:?FREERADIUS_INTERNAL_IP must be set}"
: "${NODE_HOSTNAME:?NODE_HOSTNAME must be set}"
# v0.8.1 — WG_SUBNET_NETWORK_ADDR is NO LONGER READ. Through v0.8.0 every
# NAS shared ONE gateway address (this env var, always .1 of
# WG_SUBNET_CIDR), applied here as a single static `ip address add`. Each
# NAS now gets its own dedicated /30 block (VpnWireguardNasBlock) instead
# — wg0's addresses are applied dynamically from $ADDRESSES_DIR/*.conf
# fragments (one per NAS, written by VpnProvisioningService, same pattern
# as $PEERS_DIR/*.conf for peers) inside the reconcile loop below, not a
# single value known ahead of time. See CLAUDE.md's "WireGuard /30
# Per-NAS Tunnel Blocks" section for the full reasoning. The env var
# itself is harmless to leave set in .env (unused, not an error) — kept
# out of the required-vars list above rather than actively rejected, so a
# server that hasn't cleaned up its old .env yet doesn't fail to boot.
#
# v0.10.1 PRASYARAT INFRA (B) — WG_NAS_GATEWAY_IP / TR069_MANAGEMENT_SUBNET
# / OLT_MANAGEMENT_SUBNET are now UNUSED by this script (superseded by the
# per-NAS $MGMT_DIR fragments — see the reconcile loop). Still read here
# (default empty) so a server whose old .env still sets them doesn't fail,
# same harmless-leftover posture as WG_SUBNET_NETWORK_ADDR above. Each
# NAS's own management subnet + /30 gateway now comes from its fragment,
# so a second NAS with its own TR069/OLT subnet is handled correctly, not
# just the single one these globals could ever name.
WG_NAS_GATEWAY_IP="${WG_NAS_GATEWAY_IP:-}"
TR069_MANAGEMENT_SUBNET="${TR069_MANAGEMENT_SUBNET:-}"
OLT_MANAGEMENT_SUBNET="${OLT_MANAGEMENT_SUBNET:-}"

# STILL USED — GENIEACS_CWMP_INTERNAL_IP/GENIEACS_NBI_INTERNAL_IP scope the
# FORWARD accept for a tr069-role management subnet to only those two pinned
# /32s; INFRA_TUNNEL_BLOCK_CIDR is the FORWARD accept source for an olt-role
# subnet (and the base block allowlist above + the FreeRADIUS SNAT in the
# loop). Must be pinned static IPs (docker-compose.yml), same "must not
# silently drift on container recreation" reasoning as FREERADIUS_INTERNAL_IP.
GENIEACS_CWMP_INTERNAL_IP="${GENIEACS_CWMP_INTERNAL_IP:-}"
GENIEACS_NBI_INTERNAL_IP="${GENIEACS_NBI_INTERNAL_IP:-}"
INFRA_TUNNEL_BLOCK_CIDR="${INFRA_TUNNEL_BLOCK_CIDR:-}"
# v0.10.1 Outage Engine — olt-sidecar mem-probe VLAN 9 (ICMP/TCP-connect)
# lewat tunnel, jadi ia butuh FORWARD ke subnet tr069 persis seperti
# genieacs-cwmp/nbi. Ditambahkan ke sumber role tr069 di loop reconcile.
# (.231 memang sudah di dalam INFRA_TUNNEL_BLOCK_CIDR, jadi SNAT reverse +
# base-block FORWARD sudah mencakupnya; yang kurang hanya FORWARD role
# tr069 yang sengaja sempit ke genieacs saja.)
OLT_SIDECAR_INTERNAL_IP="${OLT_SIDECAR_INTERNAL_IP:-}"

mkdir -p "$PEERS_DIR" "$ADDRESSES_DIR" "$MGMT_DIR"

# Server keypair persists on the shared vpn_wg_data volume (also mounted
# into boss-app) — generated once, unlike wg0 itself which is re-created
# fresh every container start (network namespace state, not volume state).
#
# v0.6.4: this volume is now ALSO shared with sibling nodes (wireguard-
# node2/node3, see docker-compose.yml) so all 3 nodes present the
# IDENTICAL public key — flock (not just docker-compose's depends_on,
# which only waits for "container started", not "keygen finished")
# guards against a genuine first-boot race if two sibling containers
# both reach this check before either has written the file yet.
(
    flock -x 200
    if [ ! -f "$WG_DIR/server_private.key" ]; then
        echo ">> [entrypoint] Generating WireGuard server keypair (first boot for this volume)..."
        wg genkey | tee "$WG_DIR/server_private.key" | wg pubkey > "$WG_DIR/server_public.key"
    fi
) 200>"$WG_DIR/.keygen.lock"

# boss-app (php-fpm workers run as www-data, different UID) needs to read
# server_public.key (to embed in generated Mikrotik scripts) and read/write
# peers/*.conf — same "shared volume, permissive chmod" call already made
# for vpn_pki/vpn_ccd in v0.6.2.
#
# $WG_DIR itself (the vpn_wg_data volume mount point) must ALSO be made
# traversable, not just its children — found via a real revoke-and-
# regenerate 500 error: wireguard-tools' own alpine package ships
# /etc/wireguard as 0700 root:root, which Docker preserves into the named
# volume on first mount. Chmod'ing only server_private.key/server_public.key
# and peers/ (as this entrypoint did before) left www-data unable to even
# traverse INTO $WG_DIR to reach those otherwise-permissive children —
# File::isDirectory()/makeDirectory() in VpnProvisioningService failed with
# EACCES before ever reaching the (already 0777) peers/ directory.
chmod 0755 "$WG_DIR"
chmod 0644 "$WG_DIR/server_private.key" "$WG_DIR/server_public.key"
chmod -R 0777 "$PEERS_DIR" "$ADDRESSES_DIR" "$MGMT_DIR"

SERVER_PRIVATE_KEY=$(cat "$WG_DIR/server_private.key")

# wg0 is network-namespace state, not volume state — always (re)created
# fresh on every container start. The `ip link del` guards against a plain
# `docker restart` (same container, same netns) where a previous run's wg0
# might still exist.
#
# v0.8.1 — no static `ip address add` here anymore (see WG_SUBNET_NETWORK_ADDR's
# own comment above). wg0 starts with NO address at all on a fresh
# container start; the reconcile loop below applies every known NAS's own
# /30 gateway address from $ADDRESSES_DIR fragments on its very first
# cycle (within ~10s), same latency window peers already have.
ip link del dev wg0 2>/dev/null || true
ip link add dev wg0 type wireguard
wg set wg0 listen-port "$WG_LISTEN_PORT" private-key "$WG_DIR/server_private.key"
ip link set up dev wg0

# --- Hub-and-spoke isolation (same 3-layer approach as openvpn's
# entrypoint.sh, v0.6.2) — WireGuard has no protocol-level "push route" to
# a client at all (routing is entirely the peer's own local decision), so
# this iptables allowlist is the ONLY enforcement layer here, not one of
# three like OpenVPN's ccd+push-route+iptables. ---
iptables -F FORWARD
iptables -P FORWARD DROP
# v0.8.4 — widened from a single "-d $FREERADIUS_INTERNAL_IP" to the
# WHOLE reserved infra block. Found genuinely necessary, not just a
# tidy-up: the router already has a block-wide `/ip route` (v0.8.1,
# comment "boss-vpn-infra-block-route") and a matching block-wide
# `allowed-address` — this FORWARD rule was the ONE remaining place
# still gatekeeping per-service by a single IP, confirmed for real while
# planning the rsyslog receiver (172.28.0.230): a router-initiated
# packet toward it would have been silently DROPped by this exact rule's
# old single-IP scope despite routing/WireGuard-layer trust already
# covering the whole block. Widening here is what actually delivers on
# the block's original promise ("a brand-new module just needs a free
# IP... router's allowed-address never needs touching again") — every
# FUTURE module in this block now also needs zero entrypoint.sh change,
# not just this one. The CoA rule below (FreeRADIUS-initiated, opposite
# direction) is deliberately NOT widened the same way — nothing else in
# this block currently needs to INITIATE a connection toward a NAS the
# way FreeRADIUS's CoA/Disconnect does.
iptables -A FORWARD -i wg0 -d "$INFRA_TUNNEL_BLOCK_CIDR" -j ACCEPT
iptables -A FORWARD -o wg0 -d "$WG_SUBNET_CIDR" -m state --state ESTABLISHED,RELATED -j ACCEPT

# v0.6.5 CoA/Disconnect — same narrow, deliberate reverse exception as
# openvpn/entrypoint.sh (see its own comment for the full rationale):
# NEW connections sourced from FreeRADIUS's own static IP, out through
# wg0, reaching a NAS's internal_ip. NOTE (known limitation, not a bug):
# only the SIBLING node a given NAS currently has an actual live handshake
# with can successfully deliver — this container has no way to send data
# to a peer it has never itself handshaked with (WireGuard, unlike
# OpenVPN, needs a learned endpoint per peer). CoaService therefore only
# reliably reaches a NAS that hasn't (recently) auto-switched away from
# its originally-provisioned node — see CoaService's own docblock.
iptables -A FORWARD -i eth0 -o wg0 -s "$FREERADIUS_INTERNAL_IP" -j ACCEPT

# v0.10.1 PRASYARAT INFRA (B) — the per-NAS management-subnet routing
# (TR-069 GenieACS Connection Request + OLT LibreNMS SNMP) that used to
# live here as THREE single-global env-driven blocks
# (TR069_MANAGEMENT_SUBNET / OLT_MANAGEMENT_SUBNET + a REVERSE_NAT_TARGET
# pinned to the single WG_NAS_GATEWAY_IP) is GONE — moved into the
# reconcile loop below, driven per-NAS by $MGMT_DIR fragments. The old env
# blocks could only ever describe ONE NAS system-wide: the moment a TR-069
# subnet moved to a different NAS (10.1.0.0/20 from test-x86 to ro-hotspot),
# the SNAT kept rewriting it to test-x86's hub .1 and the owning router
# dropped it. Each NAS now SNATs its own subnet to its OWN /30 gateway.
# GENIEACS_CWMP_INTERNAL_IP / GENIEACS_NBI_INTERNAL_IP / INFRA_TUNNEL_BLOCK_CIDR
# are still read (above / in the loop) for the FORWARD source scoping;
# TR069_MANAGEMENT_SUBNET / OLT_MANAGEMENT_SUBNET / WG_NAS_GATEWAY_IP are
# now UNUSED here (harmless to leave in .env, same posture as
# WG_SUBNET_NETWORK_ADDR).
#
# Flush nat POSTROUTING once at boot (clears any stale rules from a prior
# `docker restart` reusing the same netns); the reconcile loop re-adds both
# the per-NAS FreeRADIUS SNAT and the per-NAS management SNAT every cycle.
iptables -t nat -F POSTROUTING

echo ">> [entrypoint] wg0 up (pubkey $(cat "$WG_DIR/server_public.key")). Entering reconcile loop."

# Reconcile loop (same polling-restart idiom as boss-scheduler/
# boss-whatsapp-worker): `wg set`/netlink peer changes only affect THIS
# container's own network namespace, so boss-app (a separate namespace)
# can't apply them directly the way it runs `easyrsa` in-place against a
# shared PKI. Instead boss-app writes one [Peer] fragment per NAS to
# $PEERS_DIR, and this loop merges them into a full config and applies it
# with `wg syncconf`, which reconciles WITHOUT disrupting peers that didn't
# change (unlike `wg setconf`, which would replace the whole peer set).
#
# v0.6.4 health-check: piggybacks on this SAME loop rather than a separate
# background job — writes this node's own timestamp to the shared volume
# every cycle, one file per sibling node (named after NODE_HOSTNAME) so
# VpnCheckNodeHealth (boss-app, reading the same shared volume) can tell
# node1/node2/node3 apart. Same "communicate via the shared volume you
# already have" reasoning as openvpn/entrypoint.sh's own heartbeat.
while true; do
    # Real 500 found live (Langkah 3c browser testing, "Cabut & Generate
    # Ulang"): file_put_contents(/vpn-wg-data/addresses/nas-1.conf):
    # Permission denied. Root cause: the one-time boot chmod above (line
    # 92) only runs once, at container start — a file written AFTER that
    # by a root-run `docker compose exec` session (no --user flag, uid 0
    # by default; e.g. this same incident's own recovery tinker call)
    # lands root:root 0644, which a real www-data web request can then
    # never overwrite again. Exact same bug class already fixed this way
    # for docker/freeradius/entrypoint.sh's freeradius_nas_config (v0.6.5)
    # and VpnProvisioningService's own OpenVPN PKI chmod-after-every-call
    # fix (v0.6.3) — re-applying here every ~10s cycle instead of only at
    # boot self-heals a stray root-owned fragment quickly instead of
    # wedging the next real save permanently.
    chmod -R 0777 "$PEERS_DIR" "$ADDRESSES_DIR" "$MGMT_DIR" 2>/dev/null || true

    {
        echo "[Interface]"
        echo "PrivateKey = ${SERVER_PRIVATE_KEY}"
        echo "ListenPort = ${WG_LISTEN_PORT}"
        echo
        cat "$PEERS_DIR"/*.conf 2>/dev/null || true
    } > /tmp/wg0-full.conf

    wg syncconf wg0 <(wg-quick strip /tmp/wg0-full.conf) 2>&1 || echo ">> [reconcile] syncconf failed, will retry next cycle"

    # v0.8.1 — apply every known NAS's own /30 gateway address to wg0,
    # same "one fragment file per NAS, reconciled every cycle on all 3
    # nodes" pattern as the peers above, just NOT via `wg syncconf` (that
    # command only understands WireGuard's own [Interface]/[Peer] config
    # syntax, not `ip address`). `ip address add` is NOT idempotent on its
    # own (errors "File exists" on a duplicate) — checked against the
    # interface's current addresses first, one exact "IP/mask" token
    # match via `grep -qw`, so a value already applied in an earlier cycle
    # is skipped rather than re-added every ~10s.
    #
    # v0.8.4 — SAME loop also reconciles one per-NAS reverse-NAT rule for
    # traffic destined to FreeRADIUS, fixing a real production bug: the
    # old single static rule (`-s $WG_SUBNET_CIDR -j SNAT --to-source
    # $WG_NAS_GATEWAY_IP`, applied ONCE at container start, removed above)
    # matched the WHOLE /24 — every NAS's block, not just the one
    # WG_NAS_GATEWAY_IP was actually pinned for — so a SECOND NAS's own
    # traffic toward FreeRADIUS got its source rewritten to the FIRST
    # NAS's gateway address instead of its own, and FreeRADIUS's reply
    # then went to the wrong address and was silently lost. Confirmed for
    # real via packet capture on a live NAS (see CLAUDE.md's own account
    # of this incident) before writing the FIRST version of this fix.
    #
    # AMENDMENT — the first version of this fix (SNAT --to-source
    # $gw_ip, i.e. this NAS's own wg0-side gateway address, e.g.
    # 172.23.195.5) was ITSELF wrong, in a way ping could never catch:
    # FreeRADIUS's per-NAS `clients {}` block (docker/freeradius's own
    # FreeradiusVirtualServerService-generated config) is scoped to
    # `ipaddr = 172.28.0.0/24` — boss-network — NOT the 172.23.195.0/24
    # WireGuard tunnel subnet. SNAT-ing to a 172.23.195.x address made
    # every real RADIUS request arrive as an "unknown client" to
    # FreeRADIUS, which silently drops it (confirmed verbatim in
    # /opt/var/log/radius/radius.log: "Ignoring request ... from unknown
    # client 172.23.195.5 ... proto udp") — indistinguishable from a
    # network-level timeout from the NAS's own point of view, which is
    # exactly why the "verified for real" ping test in the first version
    # of this fix never caught it: ICMP has no client-ACL concept at all,
    # so it happily succeeded through a rule that real RADIUS UDP traffic
    # could never actually pass. Fixed by switching to plain MASQUERADE
    # instead of SNAT to a specific address — MASQUERADE rewrites the
    # source to whatever address THIS node's own outgoing interface
    # (eth0, boss-network) actually has, which is always inside
    # 172.28.0.0/24 by construction, on every node, with no per-node
    # config needed. (The OTHER masquerade rules in this file —
    # TR069_MANAGEMENT_SUBNET/OLT_MANAGEMENT_SUBNET — are NOT the same
    # bug and were correctly left alone: those rewrite traffic in the
    # OPPOSITE direction, a boss-network service reaching OUT into a
    # NAS's own LAN, where the NAS's `allowed-address`/firewall instead
    # needs to see a trusted wg0-side address — 172.23.195.x is the
    # CORRECT target there, not a mistake to copy from.)
    #
    # Each $ADDRESSES_DIR/*.conf fragment is still "gateway_ip/30" — only
    # the `-s` match (this NAS's own /30 block, iptables network-aligns a
    # host+mask automatically) is used now, not the address itself as a
    # rewrite target.
    #
    # v0.8.4 amendment — widened from "-d $FREERADIUS_INTERNAL_IP" to
    # "-d $INFRA_TUNNEL_BLOCK_CIDR" (whole reserved /27), renamed
    # boss-vpn-snat-freeradius-* -> boss-vpn-snat-infra-block-* to match
    # (sweep regex below updated too). Real bug found deploying the
    # rsyslog receiver (172.28.0.230): the FORWARD rule above was widened
    # to the whole block, but this POSTROUTING rule was NOT — a router-
    # initiated packet toward .230 correctly passed the FORWARD filter
    # but kept its tunnel-side source (172.23.195.x), which
    # rsyslog-receiver (an ordinary boss-network container with no route
    # back into the WireGuard tunnel subnet) could never reply to.
    # Confirmed via a real `/ping` from the NAS: 100% loss to .230 while
    # the SAME test to .225 (FreeRADIUS, still correctly masqueraded at
    # the time) got real replies — proof this specific rule, not routing
    # or the FORWARD chain, was the gap. Widening it here closes the same
    # "future module needs zero entrypoint.sh change" gap the FORWARD
    # rule's own v0.8.4 widening was meant to close in the first place —
    # this rule was the missed half of that fix.
    #
    # Idempotency via `iptables -C` (the standard idiomatic check-before-
    # add for iptables, mirroring the ip-address grep check above, which
    # can't be reused as-is since NAT rules aren't listed by `ip addr`).
    # A `-m comment` tag (unique per NAS id, parsed straight from the
    # fragment's own filename) is what makes a rule identifiable enough
    # to check/delete later — plain `-s`/`-d`/`-j` alone would already be
    # unique per NAS in practice (no two NAS share a /30), but the
    # comment makes the intent self-documenting to anyone reading
    # `iptables -t nat -L POSTROUTING -n -v` directly on a live node.
    declare -A active_snat_nas=()
    for addr_file in "$ADDRESSES_DIR"/*.conf; do
        [ -e "$addr_file" ] || continue

        nas_id=$(basename "$addr_file" .conf)
        addr=$(tr -d '[:space:]' < "$addr_file")

        if [ -n "$addr" ] && ! ip -4 address show dev wg0 | grep -qw "$addr"; then
            ip address add "$addr" dev wg0 2>&1 || echo ">> [reconcile] failed to add address $addr from $addr_file, will retry next cycle"
        fi

        if [ -n "$addr" ]; then
            active_snat_nas["$nas_id"]=1

            if ! iptables -t nat -C POSTROUTING -s "$addr" -d "$INFRA_TUNNEL_BLOCK_CIDR" -j MASQUERADE -m comment --comment "boss-vpn-snat-infra-block-${nas_id}" 2>/dev/null; then
                iptables -t nat -A POSTROUTING -s "$addr" -d "$INFRA_TUNNEL_BLOCK_CIDR" -j MASQUERADE -m comment --comment "boss-vpn-snat-infra-block-${nas_id}" \
                    2>&1 || echo ">> [reconcile] failed to add reverse-NAT rule for ${nas_id}, will retry next cycle"
            fi
        fi
    done

    # Sweep per-NAS SNAT rules whose address fragment no longer exists
    # (NAS revoked) — deleted by rule NUMBER (re-queried fresh before
    # each single delete, since removing a rule shifts every later line
    # number), not by a partial `-D <criteria>` spec, which iptables
    # only matches against a rule's FULL original specification, not a
    # comment alone.
    for stale_nas in $(iptables -t nat -L POSTROUTING -n --line-numbers 2>/dev/null | grep -oE 'boss-vpn-snat-infra-block-nas-[0-9]+' | sed 's/boss-vpn-snat-infra-block-//' | sort -u); do
        if [ -z "${active_snat_nas[$stale_nas]:-}" ]; then
            line_no=$(iptables -t nat -L POSTROUTING -n --line-numbers 2>/dev/null | grep "boss-vpn-snat-infra-block-${stale_nas}\b" | head -1 | awk '{print $1}')
            [ -n "$line_no" ] && { iptables -t nat -D POSTROUTING "$line_no" 2>/dev/null || true; }
        fi
    done

    # v0.10.1 PRASYARAT INFRA (B) — per-NAS management-subnet reconcile
    # (TR-069 GenieACS Connection Request + OLT LibreNMS SNMP). Driven by
    # $MGMT_DIR/*.conf fragments (VpnSyncRouteFragments), each line
    # "<subnet> <role> <gateway_ip>" (role tr069|olt). Replaces the old
    # single-global env blocks removed above the loop: each subnet's SNAT
    # --to-source is now the OWNING NAS's own /30 gateway, so a subnet that
    # moved between NAS (e.g. 10.1.0.0/20 test-x86 -> ro-hotspot) is SNAT'd
    # to the right hub (.5), not test-x86's .1. Idempotent (check-before-
    # add / ip route replace); swept by comment/proto below.
    declare -A active_mgmt_comments=()
    active_mgmt_subnets=""
    for mgmt_file in "$MGMT_DIR"/*.conf; do
        [ -e "$mgmt_file" ] || continue

        while read -r subnet role gw _rest; do
            [ -n "$subnet" ] && [ -n "$gw" ] || continue

            # Route out wg0 — NOT installed by `wg syncconf` (only wg-quick
            # adds routes, and this entrypoint uses plain `wg`). proto tag so
            # the route sweep below targets only our own management routes,
            # never the kernel-added connected /30 or anything unrelated.
            ip route replace "$subnet" dev wg0 proto "$MGMT_ROUTE_PROTO" 2>/dev/null \
                || echo ">> [reconcile] failed to add mgmt route $subnet, will retry next cycle"
            active_mgmt_subnets="$active_mgmt_subnets $subnet"

            subnet_tag=$(echo "$subnet" | tr './' '__')
            gw_tag=$(echo "$gw" | tr '.' '_')

            # SNAT: rewrite the infra service's real boss-network source to
            # THIS NAS's own wg0 gateway (part of the comment, so a changed
            # gateway yields a new comment and the old rule is swept) — the
            # owning router's allowed-address only trusts that /32.
            snat_comment="boss-vpn-mgmt-snat-${subnet_tag}-${gw_tag}"
            active_mgmt_comments["$snat_comment"]=1
            if ! iptables -t nat -C POSTROUTING -o wg0 -d "$subnet" -j SNAT --to-source "$gw" -m comment --comment "$snat_comment" 2>/dev/null; then
                iptables -t nat -A POSTROUTING -o wg0 -d "$subnet" -j SNAT --to-source "$gw" -m comment --comment "$snat_comment" \
                    2>&1 || echo ">> [reconcile] failed to add mgmt SNAT for $subnet, will retry next cycle"
            fi

            # FORWARD accept (infra -> NAS subnet). Source scoping by role:
            # tr069 = only genieacs-cwmp/nbi's pinned /32s (narrow, matching
            # the old GenieACS exception), olt = the whole reserved infra
            # block (matching the old LibreNMS exception + any future block
            # member). genieacs IPs are themselves inside the block, so this
            # only narrows tr069, never widens it.
            mgmt_sources=""
            case "$role" in
                tr069) mgmt_sources="$GENIEACS_CWMP_INTERNAL_IP $GENIEACS_NBI_INTERNAL_IP $OLT_SIDECAR_INTERNAL_IP" ;;
                olt)   mgmt_sources="$INFRA_TUNNEL_BLOCK_CIDR" ;;
            esac
            for src in $mgmt_sources; do
                [ -n "$src" ] || continue
                src_tag=$(echo "$src" | tr './' '__')
                fwd_comment="boss-vpn-mgmt-fwd-${subnet_tag}-${src_tag}"
                active_mgmt_comments["$fwd_comment"]=1
                if ! iptables -C FORWARD -i eth0 -o wg0 -s "$src" -d "$subnet" -j ACCEPT -m comment --comment "$fwd_comment" 2>/dev/null; then
                    iptables -A FORWARD -i eth0 -o wg0 -s "$src" -d "$subnet" -j ACCEPT -m comment --comment "$fwd_comment" \
                        2>&1 || echo ">> [reconcile] failed to add mgmt FORWARD for $subnet from $src, will retry next cycle"
                fi
            done

            # Return path (NAS subnet -> infra, established/related only).
            ret_comment="boss-vpn-mgmt-ret-${subnet_tag}"
            active_mgmt_comments["$ret_comment"]=1
            if ! iptables -C FORWARD -o eth0 -i wg0 -s "$subnet" -m state --state ESTABLISHED,RELATED -j ACCEPT -m comment --comment "$ret_comment" 2>/dev/null; then
                iptables -A FORWARD -o eth0 -i wg0 -s "$subnet" -m state --state ESTABLISHED,RELATED -j ACCEPT -m comment --comment "$ret_comment" \
                    2>&1 || echo ">> [reconcile] failed to add mgmt return FORWARD for $subnet, will retry next cycle"
            fi
        done < "$mgmt_file"
    done

    # Sweep stale management iptables rules (both chains) whose comment is
    # no longer active this cycle — subnet reassigned, OLT removed, gateway
    # changed, or fragment deleted. Line-number deletion re-queried per
    # delete (removing a rule shifts later numbers), same idiom as the
    # FreeRADIUS sweep above.
    for tbl_chain in "nat POSTROUTING" "filter FORWARD"; do
        tbl="${tbl_chain%% *}"
        chain="${tbl_chain##* }"
        for tag in $(iptables -t "$tbl" -L "$chain" -n --line-numbers 2>/dev/null | grep -oE 'boss-vpn-mgmt-[A-Za-z0-9_-]+' | sort -u); do
            if [ -z "${active_mgmt_comments[$tag]:-}" ]; then
                while :; do
                    line_no=$(iptables -t "$tbl" -L "$chain" -n --line-numbers 2>/dev/null | grep "${tag}\b" | head -1 | awk '{print $1}')
                    [ -n "$line_no" ] || break
                    iptables -t "$tbl" -D "$chain" "$line_no" 2>/dev/null || break
                done
            fi
        done
    done

    # Sweep stale management routes (proto-tagged) whose subnet is no
    # longer active — the proto tag isolates our own routes from the
    # kernel-added connected /30 routes and everything else on wg0.
    for existing_subnet in $(ip route show dev wg0 proto "$MGMT_ROUTE_PROTO" 2>/dev/null | awk '{print $1}'); do
        case " $active_mgmt_subnets " in
            *" $existing_subnet "*) : ;;
            *) ip route del "$existing_subnet" dev wg0 proto "$MGMT_ROUTE_PROTO" 2>/dev/null || true ;;
        esac
    done

    # v0.8.4 — write this node's own `wg show wg0 dump` (tab-delimited,
    # machine-parseable — NOT the pretty-printed default `wg show` output)
    # to the shared vpn_wg_data volume, which App\Console\Commands\
    # VpnSyncRouteFragments (boss-app) already mounts read-only-in-practice
    # at /vpn-wg-data. This REPLACES that command's old mechanism of
    # logging into the NAS's own router via RouterOS API just to ask
    # "which of the 3 pool nodes is your tunnel currently on" — that
    # question is fully answerable from THIS side instead (this node
    # already knows, from its own live wg0 state, which NAS public keys it
    # currently has a handshake with) — see CLAUDE.md's "Router API Login
    # Removal" section for the full investigation/reasoning. Confirmed
    # this is genuinely necessary and not something `boss-app` could do
    # unprompted: `boss-app` has no Docker exec access into this container
    # (deliberate stance since v0.6.2) and no wg0 interface of its own —
    # a file write from the SAME container that owns the interface is the
    # only path, same idiom as the `heartbeat-*` file immediately below.
    #
    # Line 1 of `wg show dump` is the INTERFACE line
    # (private-key\tpublic-key\tlisten-port\tfwmark) — field 1 (this
    # node's own private WireGuard key) is deliberately replaced with the
    # literal string REDACTED before writing. Not fixing a real
    # vulnerability (this exact same private key already sits in this
    # same shared volume as `server_private.key`, readable by boss-app
    # today, a pre-existing accepted posture — see wg_peers_dir's own
    # docblock in config/services.php) — just no reason to needlessly
    # duplicate a secret into a second file when the reader
    # (VpnSyncRouteFragments) never needs anything from that field beyond
    # column 3 (listen-port). Every subsequent line is one PEER
    # (public-key\tpreshared-key\tendpoint\tallowed-ips\tlatest-handshake
    # \ttransfer-rx\ttransfer-tx\tpersistent-keepalive) — VpnSyncRouteFragments
    # only reads columns 1 (public-key, matched against
    # vpn_accounts.public_key) and 5 (latest-handshake, a Unix timestamp,
    # 0 meaning "never handshaked").
    #
    # Atomic write (tmp file + `mv`, same idiom already used for the
    # per-NAS address/route fragments elsewhere in this script) — a
    # reader on the boss-app side must never observe a partially-written
    # file mid-write.
    wg show wg0 dump 2>/dev/null | awk 'BEGIN{FS=OFS="\t"} NR==1{$1="REDACTED"} {print}' > "$WG_DIR/wg-status-${NODE_HOSTNAME}.tmp" \
        && mv "$WG_DIR/wg-status-${NODE_HOSTNAME}.tmp" "$WG_DIR/wg-status-${NODE_HOSTNAME}"

    date +%s > "$WG_DIR/heartbeat-${NODE_HOSTNAME}"

    sleep 10
done
