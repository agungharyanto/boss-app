// Package webhook mem-port PERSIS notifySessionStatus() dari
// whatsapp-gateway/src/webhook.js — payload dan endpoint tujuan WAJIB
// identik byte-untuk-byte dengan yang App\Http\Controllers\Api\V1\
// WhatsappWebhookController::sessionStatus() -> WhatsappSessionService::
// updateStatusFromWebhook() harapkan HARI INI (dikonfirmasi dari pembacaan
// langsung kedua file itu, bukan tebakan):
//
//	{ "session_key": "...", "status": "qr_pending"|"connected"|"disconnected"|"logged_out",
//	  "phone_number"?: "...", "qr_code_data"?: "..." }
//
// Fire-and-forget dengan log kegagalan — webhook yang gagal terkirim
// dipulihkan lewat WhatsappSessionService::reconcileFromGateway()
// (whatsapp:check-session-health, ->hourly()) yang membaca GET /sessions.
package webhook

import (
	"bytes"
	"encoding/json"
	"fmt"
	"log/slog"
	"net/http"
	"strconv"
	"time"

	"whatsapp-gateway/internal/hmacsig"
)

// MessageTypePollVote — nilai field "type" pada IncomingMessagePayload untuk
// jawaban poll (v0.10.3). Pesan teks/media biasa mengosongkan "type"
// (omitempty) — Laravel memperlakukan kosong sebagai pesan biasa.
const MessageTypePollVote = "poll_vote"

type Notifier struct {
	laravelBaseURL string
	hmacSecret     string
	client         *http.Client
}

func NewNotifier(laravelBaseURL, hmacSecret string) *Notifier {
	return &Notifier{
		laravelBaseURL: laravelBaseURL,
		hmacSecret:     hmacSecret,
		client:         &http.Client{Timeout: 10 * time.Second},
	}
}

type StatusPayload struct {
	SessionKey  string  `json:"session_key"`
	Status      string  `json:"status"`
	PhoneNumber *string `json:"phone_number,omitempty"`
	QRCodeData  *string `json:"qr_code_data,omitempty"`
	// QrExpired — HANYA dikirim `true` (never `false`) saat QR channel
	// whatsmeow genuinely habis TANPA di-scan (drainQRChannel()'s "timeout"
	// case, bukan yang pertama — lihat internal/session/manager.go). Status
	// yang dikirim bersamaan TETAP "qr_pending" (TIDAK berubah jadi
	// "disconnected" — status itu sudah dipakai untuk skenario transient-
	// reconnect yang semantiknya beda total, lihat disconnectAndScheduleReconnect()).
	// Laravel me-reset qr_expired_at ke null sendiri begitu QRCodeData
	// terisi lagi (kode baru genuinely muncul) — sisi Go tidak perlu
	// mengirim "false" eksplisit untuk itu.
	QrExpired *bool `json:"qr_expired,omitempty"`
}

// NotifySessionStatus mengirim event status sesi ke Laravel. Dipanggil dari
// goroutine terpisah oleh internal/session — TIDAK PERNAH memblokir alur
// koneksi Baileys/whatsmeow menunggu respons Laravel.
func (n *Notifier) NotifySessionStatus(payload StatusPayload) {
	body, err := json.Marshal(payload)
	if err != nil {
		slog.Error("webhook: failed to marshal payload", "err", err, "payload", payload)

		return
	}

	timestamp := time.Now().Unix()
	signature := hmacsig.Sign(n.hmacSecret, string(body), timestamp)

	req, err := http.NewRequest(http.MethodPost, n.laravelBaseURL+"/api/v1/whatsapp/webhook/session-status", bytes.NewReader(body))
	if err != nil {
		slog.Error("webhook: failed to build request", "err", err)

		return
	}

	req.Header.Set("Content-Type", "application/json")
	req.Header.Set("X-Whatsapp-Timestamp", strconv.FormatInt(timestamp, 10))
	req.Header.Set("X-Whatsapp-Signature", signature)

	resp, err := n.client.Do(req)
	if err != nil {
		slog.Error("webhook: failed to POST session-status to Laravel", "err", err, "payload", payload)

		return
	}
	defer resp.Body.Close()

	if resp.StatusCode < 200 || resp.StatusCode >= 300 {
		slog.Warn("webhook: session-status rejected by Laravel", "status", resp.StatusCode, "payload", payload)
	}
}

// StrPtr adalah helper kecil untuk membangun StatusPayload — field opsional
// json harus *string, bukan string kosong, supaya "phone_number": null
// (bukan "") saat memang tidak ada nilainya.
func StrPtr(s string) *string { return &s }

// BoolPtr — padanan StrPtr untuk QrExpired (*bool, omitempty — cuma
// dikirim saat genuinely true).
func BoolPtr(b bool) *bool { return &b }

// IncomingMessagePayload — v0.13.1, listener pesan masuk. session_key sama
// dengan yang dipakai StatusPayload (reseller_id atau literal "direct").
// sender_phone SUDAH dikonversi ke format lokal "0xxx" (lihat
// jidnorm.ToLocalIndonesian) di pemanggil, bukan di sini — package ini tidak
// tahu apa-apa soal format nomor, cuma bawa payload apa adanya persis pola
// StatusPayload.
type IncomingMessagePayload struct {
	SessionKey  string `json:"session_key"`
	SenderPhone string `json:"sender_phone"`
	// IsLid — true kalau SenderPhone di atas adalah raw WhatsApp LID
	// (Linked ID), BUKAN nomor telepon asli — terjadi saat pengirim
	// pakai AddressingMode LID dan resolusi ke PN gagal di SEMUA fallback
	// (SenderAlt kosong DAN tidak ada mapping tersimpan di LIDStore
	// lokal, lihat internal/session/manager.go::resolveSenderPhone()).
	// false berarti SenderPhone genuinely nomor telepon (baik pengirim
	// AddressingMode PN dari awal, maupun LID yang berhasil di-resolve).
	IsLid     bool   `json:"is_lid"`
	ChatJID   string `json:"chat_jid"`
	Text      string `json:"text"`
	MessageID string `json:"message_id"`
	Timestamp int64  `json:"timestamp"`
	PushName  string `json:"push_name"`

	// v0.10.3 — grup teknisi 2 arah.
	// Type: "poll_vote" untuk jawaban poll; kosong untuk teks/media biasa.
	// IsGroup: true kalau ChatJID adalah grup (@g.us) — gateway sudah
	// memastikan JID grup ada di allowlist inbound sebelum meneruskan.
	// QuotedMessageID/QuotedText: dari ContextInfo kalau pesan ini me-reply
	// pesan lain (mis. teknisi reply ke pesan alert tanpa mengetik kode).
	// PollMessageID + SelectedOptions (nama opsi) + SelectedOptionHashes (hex,
	// cadangan): hanya terisi untuk Type=poll_vote.
	Type                 string   `json:"type,omitempty"`
	IsGroup              bool     `json:"is_group"`
	QuotedMessageID      string   `json:"quoted_message_id,omitempty"`
	QuotedText           string   `json:"quoted_text,omitempty"`
	PollMessageID        string   `json:"poll_message_id,omitempty"`
	SelectedOptions      []string `json:"selected_options,omitempty"`
	SelectedOptionHashes []string `json:"selected_option_hashes,omitempty"`

	// v0.13.6 — field media (omitempty; kosong untuk pesan teks biasa). File
	// sudah DIUNDUH+disimpan gateway ke volume bersama; MediaPath relatif
	// terhadap WA_INCOMING_MEDIA_DIR. Caption dibawa terpisah dari Text (Text
	// dibiarkan kosong untuk media supaya caption tidak dobel).
	MediaType string `json:"media_type,omitempty"`
	Mime      string `json:"mime,omitempty"`
	FileName  string `json:"file_name,omitempty"`
	FileSize  int64  `json:"file_size,omitempty"`
	Caption   string `json:"caption,omitempty"`
	MediaPath string `json:"media_path,omitempty"`
	Sha256    string `json:"sha256,omitempty"`
}

// NotifyIncomingMessage — pola PERSIS NotifySessionStatus() di atas: HMAC
// sign, fire-and-forget, TIDAK ADA retry (dicek eksplisit sebelum
// implementasi — NotifySessionStatus juga tidak retry, dipulihkan lewat
// polling GET /sessions terpisah untuk status sesi). Pesan masuk TIDAK
// PUNYA mekanisme pemulihan setara — kalau POST ini gagal, pesan itu hilang
// permanen di v0.13.1 ini (tidak ada endpoint "riwayat pesan" whatsmeow yang
// bisa di-reconcile ulang seperti GET /sessions) — risiko yang sudah
// dilaporkan & diterima saat decision-gate, dicatat di sini sebagai jejak,
// bukan diselesaikan di sub-versi ini.
// postIncomingMessage — satu upaya POST. Mengembalikan (statusCode, error):
// error non-nil untuk kegagalan transport ATAU status non-2xx, supaya pemanggil
// (NotifyIncomingMessageRetry) bisa memutuskan retry. Isi base64/media TIDAK
// pernah di-log di sini.
func (n *Notifier) postIncomingMessage(payload IncomingMessagePayload) (int, error) {
	body, err := json.Marshal(payload)
	if err != nil {
		return 0, fmt.Errorf("marshal: %w", err)
	}

	timestamp := time.Now().Unix()
	signature := hmacsig.Sign(n.hmacSecret, string(body), timestamp)

	req, err := http.NewRequest(http.MethodPost, n.laravelBaseURL+"/api/v1/whatsapp/webhook/incoming-message", bytes.NewReader(body))
	if err != nil {
		return 0, fmt.Errorf("build request: %w", err)
	}

	req.Header.Set("Content-Type", "application/json")
	req.Header.Set("X-Whatsapp-Timestamp", strconv.FormatInt(timestamp, 10))
	req.Header.Set("X-Whatsapp-Signature", signature)

	resp, err := n.client.Do(req)
	if err != nil {
		return 0, fmt.Errorf("do: %w", err)
	}
	defer resp.Body.Close()

	if resp.StatusCode < 200 || resp.StatusCode >= 300 {
		return resp.StatusCode, fmt.Errorf("non-2xx status %d", resp.StatusCode)
	}

	return resp.StatusCode, nil
}

// NotifyIncomingMessage — satu upaya, fire-and-forget (dipakai jalur MEDIA
// v0.13.6, yang punya mekanisme pemulihan sendiri lewat command reconcile).
func (n *Notifier) NotifyIncomingMessage(payload IncomingMessagePayload) {
	if _, err := n.postIncomingMessage(payload); err != nil {
		slog.Warn("webhook: incoming-message gagal (tanpa retry)", "err", err, "sessionKey", payload.SessionKey, "messageId", payload.MessageID)
	}
}

// NotifyIncomingMessageRetry — v0.10.3: retry ringan 3x dengan backoff singkat,
// untuk pesan TEKS & POLL VOTE (jalur percakapan grup gangguan terlalu penting
// untuk hilang karena satu kegagalan transien — webhook tetap fire-and-forget,
// tanpa mekanisme reconcile seperti media). Dipanggil dari goroutine oleh
// pemanggil (backoff sleep tidak boleh memblokir event loop whatsmeow).
func (n *Notifier) NotifyIncomingMessageRetry(payload IncomingMessagePayload) {
	backoffs := []time.Duration{0, 500 * time.Millisecond, 1500 * time.Millisecond}

	for attempt, wait := range backoffs {
		if wait > 0 {
			time.Sleep(wait)
		}

		status, err := n.postIncomingMessage(payload)
		if err == nil {
			return
		}

		slog.Warn("webhook: incoming-message retry", "attempt", attempt+1, "status", status, "err", err, "sessionKey", payload.SessionKey, "messageId", payload.MessageID)
	}

	slog.Error("webhook: incoming-message gagal setelah 3x retry — pesan hilang", "sessionKey", payload.SessionKey, "messageId", payload.MessageID)
}
