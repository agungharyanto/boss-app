// groups.go — v0.10.3 (WA grup teknisi 2 arah). Dua kebutuhan baru yang tidak
// ada di gateway 1:1 sebelumnya:
//
//  1. Allowlist JID grup inbound — gateway TIDAK menarik config dari Laravel
//     (lihat docs/whatsapp-gateway-api-surface.md), jadi daftar JID grup yang
//     boleh diteruskan ke webhook disimpan di DB gateway sendiri
//     (boss_inbound_group_allowlist, sibling boss_session_keys — database
//     whatsmeow_store yang sama, terpisah dari tabel internal whatsmeow).
//     Persisten antar-restart; Laravel menyinkronkannya lewat PUT
//     /groups/inbound-allowlist saat pengaturan outage berubah + command
//     berkala. Default KOSONG → NOL grup diteruskan (gateway tetap membuang
//     semua pesan grup sampai Laravel mendaftarkan JID secara eksplisit).
//
//  2. Pemetaan jawaban poll → nama opsi. whatsmeow DecryptPollVote hanya
//     mengembalikan HASH SHA-256 nama opsi (bukan teksnya). Karena gateway
//     yang membuat poll, ia menyimpan daftar nama opsi per poll_message_id
//     (boss_outgoing_polls) supaya bisa memetakan hash balik ke nama saat
//     vote masuk — persisten supaya tahan restart gateway. matchPollHashesToNames
//     memakai whatsmeow.HashPollOptions (fungsi yang sama dipakai klien WA
//     untuk membangun vote) sehingga pencocokan pasti konsisten.
package session

import (
	"bytes"
	"context"
	"encoding/json"
	"fmt"
	"log/slog"

	"go.mau.fi/whatsmeow"
)

// ensureGroupTables membuat dua tabel milik gateway (idempoten) di database
// whatsmeow_store — pola persis boss_session_keys di NewManager.
func (m *Manager) ensureGroupTables(ctx context.Context) error {
	if _, err := m.db.ExecContext(ctx, `
		CREATE TABLE IF NOT EXISTS boss_inbound_group_allowlist (
			jid TEXT PRIMARY KEY,
			created_at TIMESTAMPTZ NOT NULL DEFAULT now()
		)
	`); err != nil {
		return fmt.Errorf("failed to ensure boss_inbound_group_allowlist table: %w", err)
	}

	if _, err := m.db.ExecContext(ctx, `
		CREATE TABLE IF NOT EXISTS boss_outgoing_polls (
			poll_message_id TEXT PRIMARY KEY,
			options JSONB NOT NULL,
			created_at TIMESTAMPTZ NOT NULL DEFAULT now()
		)
	`); err != nil {
		return fmt.Errorf("failed to ensure boss_outgoing_polls table: %w", err)
	}

	return nil
}

// loadGroupAllowlist memuat seluruh JID allowlist dari DB ke peta in-memory
// (m.groupAllowlist). Dipanggil saat boot dan setiap kali allowlist diganti.
func (m *Manager) loadGroupAllowlist(ctx context.Context) {
	rows, err := m.db.QueryContext(ctx, `SELECT jid FROM boss_inbound_group_allowlist`)
	if err != nil {
		slog.Error("loadGroupAllowlist: query gagal", "err", err)

		return
	}
	defer rows.Close()

	// Bersihkan peta lama dulu supaya penggantian benar-benar menggantikan
	// (bukan menumpuk).
	m.groupAllowlist.Range(func(k, _ interface{}) bool {
		m.groupAllowlist.Delete(k)

		return true
	})

	n := 0
	for rows.Next() {
		var jid string
		if err := rows.Scan(&jid); err != nil {
			slog.Error("loadGroupAllowlist: scan gagal", "err", err)

			continue
		}

		m.groupAllowlist.Store(jid, true)
		n++
	}

	slog.Info("inbound group allowlist dimuat", "count", n)
}

// isGroupAllowed — murni baca peta in-memory, dipanggil per pesan grup masuk
// (harus cepat). Tidak sentuh DB.
func (m *Manager) isGroupAllowed(jid string) bool {
	_, ok := m.groupAllowlist.Load(jid)

	return ok
}

// GroupAllowlistCount — jumlah JID di allowlist (untuk logging/response, tanpa
// membocorkan JID-nya).
func (m *Manager) GroupAllowlistCount() int {
	n := 0
	m.groupAllowlist.Range(func(_, _ interface{}) bool {
		n++

		return true
	})

	return n
}

// ReplaceGroupAllowlist mengganti SELURUH allowlist (wholesale replace, pola
// sama rewrite chap-secrets L2TP) dalam satu transaksi, lalu memuat ulang peta
// in-memory. JID kosong diabaikan.
func (m *Manager) ReplaceGroupAllowlist(ctx context.Context, jids []string) error {
	tx, err := m.db.BeginTx(ctx, nil)
	if err != nil {
		return fmt.Errorf("begin tx: %w", err)
	}
	defer func() { _ = tx.Rollback() }()

	if _, err := tx.ExecContext(ctx, `DELETE FROM boss_inbound_group_allowlist`); err != nil {
		return fmt.Errorf("clear allowlist: %w", err)
	}

	for _, j := range jids {
		if j == "" {
			continue
		}

		if _, err := tx.ExecContext(ctx, `INSERT INTO boss_inbound_group_allowlist (jid) VALUES ($1) ON CONFLICT (jid) DO NOTHING`, j); err != nil {
			return fmt.Errorf("insert allowlist jid: %w", err)
		}
	}

	if err := tx.Commit(); err != nil {
		return fmt.Errorf("commit allowlist: %w", err)
	}

	m.loadGroupAllowlist(ctx)

	return nil
}

// storePollOptions menyimpan daftar nama opsi untuk poll yang BARU dikirim bot,
// dikunci poll_message_id. Dipanggil dari SendGroupPoll setelah SendMessage
// sukses. Prune best-effort baris >30 hari supaya tidak tumbuh tak terbatas.
func (m *Manager) storePollOptions(pollMessageID string, options []string) {
	payload, err := json.Marshal(options)
	if err != nil {
		slog.Error("storePollOptions: marshal gagal", "pollMessageId", pollMessageID, "err", err)

		return
	}

	if _, err := m.db.ExecContext(m.ctx, `
		INSERT INTO boss_outgoing_polls (poll_message_id, options) VALUES ($1, $2)
		ON CONFLICT (poll_message_id) DO UPDATE SET options = EXCLUDED.options
	`, pollMessageID, payload); err != nil {
		slog.Error("storePollOptions: insert gagal", "pollMessageId", pollMessageID, "err", err)
	}

	if _, err := m.db.ExecContext(m.ctx, `DELETE FROM boss_outgoing_polls WHERE created_at < now() - interval '30 days'`); err != nil {
		slog.Warn("storePollOptions: prune gagal", "err", err)
	}
}

// loadPollOptions mengambil daftar nama opsi untuk poll_message_id. Mengembalikan
// nil kalau tidak ada (poll dibuat sebelum restart lama + sudah di-prune, atau
// poll bukan buatan bot ini) — pemanggil fallback ke hash hex di webhook.
func (m *Manager) loadPollOptions(pollMessageID string) []string {
	var payload []byte
	if err := m.db.QueryRowContext(m.ctx, `SELECT options FROM boss_outgoing_polls WHERE poll_message_id = $1`, pollMessageID).Scan(&payload); err != nil {
		return nil
	}

	var options []string
	if err := json.Unmarshal(payload, &options); err != nil {
		slog.Warn("loadPollOptions: unmarshal gagal", "pollMessageId", pollMessageID, "err", err)

		return nil
	}

	return options
}

// matchPollHashesToNames memetakan hash opsi terpilih (dari DecryptPollVote)
// kembali ke nama opsi. Memakai whatsmeow.HashPollOptions — fungsi yang SAMA
// dipakai saat membangun poll/vote — jadi hash pasti konsisten. Fungsi MURNI
// (tanpa *Manager/DB) supaya bisa dites tanpa koneksi WhatsApp.
func matchPollHashesToNames(options []string, voteHashes [][]byte) []string {
	if len(options) == 0 || len(voteHashes) == 0 {
		return nil
	}

	optHashes := whatsmeow.HashPollOptions(options)

	var names []string
	for _, vh := range voteHashes {
		for i, oh := range optHashes {
			if bytes.Equal(vh, oh) {
				names = append(names, options[i])

				break
			}
		}
	}

	return names
}
