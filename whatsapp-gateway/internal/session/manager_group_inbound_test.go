package session

import (
	"crypto/sha256"
	"testing"

	"go.mau.fi/whatsmeow"
	"go.mau.fi/whatsmeow/proto/waE2E"
	"google.golang.org/protobuf/proto"
)

// v0.10.3 — gerbang penerusan pesan masuk. IsFromMe SELALU dibuang; grup HANYA
// diteruskan bila JID-nya di allowlist; 1:1 selalu diteruskan.
func TestShouldProcessIncoming(t *testing.T) {
	cases := []struct {
		name                            string
		isFromMe, isGroup, groupAllowed bool
		want                            bool
	}{
		{"pesan 1:1 masuk diteruskan", false, false, false, true},
		{"pesan dari device sendiri dibuang", true, false, false, false},
		{"pesan dari device sendiri dibuang walau grup allowed", true, true, true, false},
		{"grup terdaftar diteruskan", false, true, true, true},
		{"grup TIDAK terdaftar dibuang", false, true, false, false},
	}

	for _, c := range cases {
		t.Run(c.name, func(t *testing.T) {
			if got := shouldProcessIncoming(c.isFromMe, c.isGroup, c.groupAllowed); got != c.want {
				t.Fatalf("shouldProcessIncoming(%v,%v,%v) = %v, want %v", c.isFromMe, c.isGroup, c.groupAllowed, got, c.want)
			}
		})
	}
}

// isGroupAllowed murni baca peta in-memory — bisa dites tanpa DB/koneksi WA.
func TestIsGroupAllowed(t *testing.T) {
	m := &Manager{}
	m.groupAllowlist.Store("120363000000000001@g.us", true)

	if !m.isGroupAllowed("120363000000000001@g.us") {
		t.Fatalf("JID terdaftar harus allowed")
	}
	if m.isGroupAllowed("120363999999999999@g.us") {
		t.Fatalf("JID tidak terdaftar tidak boleh allowed")
	}
	if m.isGroupAllowed("") {
		t.Fatalf("JID kosong tidak boleh allowed")
	}
	if n := m.GroupAllowlistCount(); n != 1 {
		t.Fatalf("GroupAllowlistCount = %d, want 1", n)
	}
}

// extractQuoted mengambil StanzaID + teks quoted dari ContextInfo pesan reply —
// dipakai supaya teknisi bisa menjawab dengan me-reply pesan alert.
func TestExtractQuoted_ReplyMessage(t *testing.T) {
	msg := &waE2E.Message{
		ExtendedTextMessage: &waE2E.ExtendedTextMessage{
			Text: proto.String("sedang otw"),
			ContextInfo: &waE2E.ContextInfo{
				StanzaID:      proto.String("ALERTMSGID123"),
				QuotedMessage: &waE2E.Message{Conversation: proto.String("Ada gangguan G0123 di NAS")},
			},
		},
	}

	id, text := extractQuoted(msg)
	if id != "ALERTMSGID123" {
		t.Fatalf("quotedID = %q, want ALERTMSGID123", id)
	}
	if text != "Ada gangguan G0123 di NAS" {
		t.Fatalf("quotedText = %q", text)
	}
}

// Pesan teks biasa (bukan reply) → quoted kosong.
func TestExtractQuoted_PlainMessage(t *testing.T) {
	msg := &waE2E.Message{Conversation: proto.String("G0123 YA 60")}

	id, text := extractQuoted(msg)
	if id != "" || text != "" {
		t.Fatalf("pesan non-reply harus quoted kosong, got id=%q text=%q", id, text)
	}
}

// matchPollHashesToNames memetakan hash opsi terpilih balik ke nama, memakai
// whatsmeow.HashPollOptions (konsisten dengan yang dipakai klien WA).
func TestMatchPollHashesToNames(t *testing.T) {
	options := []string{"Ya, saya kerjakan", "Tidak ada pekerjaan", "Sudah selesai"}

	// Pilih opsi ke-0 dan ke-2.
	selected := whatsmeow.HashPollOptions([]string{"Ya, saya kerjakan", "Sudah selesai"})

	names := matchPollHashesToNames(options, selected)
	if len(names) != 2 {
		t.Fatalf("expected 2 nama, got %d (%v)", len(names), names)
	}
	if names[0] != "Ya, saya kerjakan" || names[1] != "Sudah selesai" {
		t.Fatalf("nama tidak cocok: %v", names)
	}
}

// Hash yang tidak dikenal (opsi yang tidak pernah ada di poll) diabaikan,
// bukan bikin panic/entri kosong.
func TestMatchPollHashesToNames_UnknownHashIgnored(t *testing.T) {
	options := []string{"Ya", "Tidak"}

	unknown := sha256.Sum256([]byte("opsi yang tidak pernah ada"))
	names := matchPollHashesToNames(options, [][]byte{unknown[:]})
	if len(names) != 0 {
		t.Fatalf("hash tak dikenal harus diabaikan, got %v", names)
	}

	// options kosong → nil tanpa panic.
	if got := matchPollHashesToNames(nil, [][]byte{unknown[:]}); got != nil {
		t.Fatalf("options kosong harus nil, got %v", got)
	}
}
