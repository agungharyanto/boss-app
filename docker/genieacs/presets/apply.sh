#!/bin/sh
# v0.29.2 — Pasang (idempotent, upsert) preset + provision "boss-*" GenieACS ke
# mongo yang sedang berjalan, dan (opsional) ubah precondition preset "default"
# lama. Manual, tidak dijalankan entrypoint mana pun (BOSS-001: disimpan di git
# untuk reproducibility, bukan karena jalan sendiri).
#
# PERBAIKAN env (v0.29.2): versi lama memakai ${MONGO_DB_USER}/${MONGO_DB_PASSWORD}/
# ${MONGO_DB_NAME} yang TIDAK ADA di container mongo (var sebenarnya
# MONGO_INITDB_ROOT_USERNAME/MONGO_INITDB_ROOT_PASSWORD) -> URI userinfo kosong
# -> gagal konek ("URI contained empty userinfo"). Kini konek ke /admin lalu
# db.getSiblingDB('genieacs'), sama pola yang terbukti dipakai saat audit.
#
# DUA kelompok preset:
#   LAMA (fleet, channel "default") = provision default + default-optical +
#     default-pppoe. ISINYA TIDAK disentuh skrip ini (sudah live, tak berubah di
#     Fase 1). Hanya PRECONDITION-nya di-$set bila DEFAULT_PRESET_PRECONDITION
#     diisi (Fase 1: kecualikan 3 SN uji).
#   BARU (v0.29.2) = boss-discovery / boss-hosts / boss-optical / boss-pppoe,
#     MASING-MASING channel sendiri (Keputusan D: fault satu channel tidak
#     menghentikan channel lain). Konvergen: {path} daily/hourly (bukan minutes),
#     nol indeks hardcode (lihat boss-*.js). Precondition dari
#     BOSS_PRESET_PRECONDITION.
#
# Variabel (di-set via `docker compose exec -e`):
#   BOSS_PRESET_PRECONDITION     (WAJIB) precondition 4 preset boss-*.
#       Fase 1: 'DeviceID.SerialNumber = "SNa" OR DeviceID.SerialNumber = "SNb"
#                OR DeviceID.SerialNumber = "SNc"' (HANYA 3 modem uji).
#       Fase 2 (rollout fleet, setelah lampu hijau): 'true'.
#   DEFAULT_PRESET_PRECONDITION  (opsional) bila diisi, $set precondition preset
#       "default". Fase 1: 'DeviceID.SerialNumber <> "SNa" AND
#       DeviceID.SerialNumber <> "SNb" AND DeviceID.SerialNumber <> "SNc"'.
#       Dikosongkan -> preset "default" TIDAK disentuh sama sekali.
#   Nilai precondition dibaca mongosh dari process.env (BUKAN diinterpolasi
#   shell) -> aman walau berisi tanda kutip/spasi.
#
# Usage (dari repo root, stack sudah up):
#   for f in boss-discovery boss-hosts boss-optical boss-pppoe apply; do \
#     docker compose cp docker/genieacs/presets/$f.js mongo:/tmp/$f.js 2>/dev/null; done
#   docker compose cp docker/genieacs/presets/apply.sh mongo:/tmp/apply.sh
#   docker compose exec \
#     -e BOSS_PRESET_PRECONDITION='...' \
#     -e DEFAULT_PRESET_PRECONDITION='...' \
#     mongo sh /tmp/apply.sh
#   docker compose restart genieacs-cwmp   # WAJIB: dokumen preset/provision BARU
#                                          # baru efektif setelah cwmp di-restart
#                                          # (cache ~5,5 menit hanya untuk EDIT
#                                          # dokumen yang SUDAH ada).

set -e

: "${BOSS_PRESET_PRECONDITION:?BOSS_PRESET_PRECONDITION wajib di-set}"

MONGO_URI="mongodb://${MONGO_INITDB_ROOT_USERNAME}:${MONGO_INITDB_ROOT_PASSWORD}@localhost/admin?authSource=admin"

mongosh --quiet "$MONGO_URI" --eval "
const gdb = db.getSiblingDB('genieacs');
const boss = process.env.BOSS_PRESET_PRECONDITION;
const defPre = process.env.DEFAULT_PRESET_PRECONDITION || '';

const files = {
  'boss-discovery': '/tmp/boss-discovery.js',
  'boss-hosts':     '/tmp/boss-hosts.js',
  'boss-optical':   '/tmp/boss-optical.js',
  'boss-pppoe':     '/tmp/boss-pppoe.js'
};

for (const name in files) {
  const script = require('fs').readFileSync(files[name], 'utf8');
  gdb.provisions.updateOne({ _id: name }, { \$set: { script: script } }, { upsert: true });
  gdb.presets.updateOne(
    { _id: name },
    { \$set: {
        weight: 0,
        precondition: boss,
        channel: name,
        configurations: [ { type: 'provision', name: name, args: [] } ]
    } },
    { upsert: true }
  );
  print('upsert preset+provision ' + name);
}
print('precondition boss-*: ' + boss);

if (defPre !== '') {
  const r = gdb.presets.updateOne({ _id: 'default' }, { \$set: { precondition: defPre } });
  print('default precondition di-set (matched=' + r.matchedCount + ', modified=' + r.modifiedCount + '): ' + defPre);
} else {
  print('default precondition TIDAK disentuh (DEFAULT_PRESET_PRECONDITION kosong)');
}

print('Selesai. JANGAN lupa: docker compose restart genieacs-cwmp');
"
