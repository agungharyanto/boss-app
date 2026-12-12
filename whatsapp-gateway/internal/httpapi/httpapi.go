// Package httpapi mereplikasi PERSIS 5 endpoint whatsapp-gateway/index.js
// (Node) — termasuk INKONSISTENSI envelope response yang sudah
// terdokumentasi di docs/whatsapp-gateway-api-surface.md (sessions/
// qr_code_data/pairing_code di level TERATAS, bukan di dalam "data") —
// SENGAJA TIDAK "diperbaiki" ke konsisten, supaya sisi Laravel
// (WhatsappSessionService) tidak perlu diubah sama sekali.
package httpapi

import (
	"bytes"
	"encoding/base64"
	"encoding/json"
	"io"
	"log/slog"
	"net/http"
	"path/filepath"
	"strings"
	"unicode/utf8"

	"whatsapp-gateway/internal/hmacsig"
	"whatsapp-gateway/internal/session"
)

const (
	// mediaMaxDecodedBytes — batas ukuran file SETELAH di-decode base64
	// (16 MB, keputusan terkunci Agung). mediaMaxBodyBytes — batas ukuran
	// BODY HTTP khusus rute media (base64 ~+33% dari 16 MB + overhead JSON);
	// 24 MB memberi margin. Rute lain (teks) TIDAK memakai batas ini.
	mediaMaxDecodedBytes = 16 << 20
	mediaMaxBodyBytes    = 24 << 20

	mediaMaxCaptionChars = 1024
)

// mediaMimeWhitelist — satu-satunya MIME yang diterima (keputusan terkunci).
var mediaMimeWhitelist = map[string]bool{
	"image/jpeg":      true,
	"image/png":       true,
	"application/pdf": true,
}

type Server struct {
	manager    *session.Manager
	hmacSecret string
}

func NewServer(manager *session.Manager, hmacSecret string) *Server {
	return &Server{manager: manager, hmacSecret: hmacSecret}
}

func (s *Server) Routes() http.Handler {
	mux := http.NewServeMux()

	mux.HandleFunc("GET /sessions", s.withHMAC(s.handleListSessions))
	mux.HandleFunc("GET /sessions/{sessionKey}/health", s.withHMAC(s.handleHealth))
	mux.HandleFunc("GET /sessions/{sessionKey}/qr", s.withHMAC(s.handleQR))
	mux.HandleFunc("POST /sessions/{sessionKey}/pair", s.withHMAC(s.handlePair))
	mux.HandleFunc("POST /sessions/{sessionKey}/logout", s.withHMAC(s.handleLogout))
	mux.HandleFunc("POST /sessions/{sessionKey}/send", s.withHMAC(s.handleSend))
	mux.HandleFunc("GET /sessions/{sessionKey}/groups", s.withHMAC(s.handleListGroups))
	// v0.10.7 — peserta sebuah grup (?group_jid=...) untuk validasi @mention.
	mux.HandleFunc("GET /sessions/{sessionKey}/group-participants", s.withHMAC(s.handleGroupParticipants))
	mux.HandleFunc("POST /sessions/{sessionKey}/send-group", s.withHMAC(s.handleSendGroup))
	// v0.10.3 — grup teknisi 2 arah. Allowlist JID grup inbound (global, bukan
	// per-sesi) + kirim poll ke grup.
	mux.HandleFunc("PUT /groups/inbound-allowlist", s.withHMAC(s.handleSetGroupAllowlist))
	mux.HandleFunc("POST /sessions/{sessionKey}/send-group-poll", s.withHMAC(s.handleSendGroupPoll))
	// v0.13.5.1 — kirim media (1 lampiran per request, base64-in-JSON). Batas
	// body KHUSUS rute ini; HMAC verifikasi sama persis.
	mux.HandleFunc("POST /sessions/{sessionKey}/send-media", s.withHMACMaxBytes(mediaMaxBodyBytes, s.handleSendMedia))
	mux.HandleFunc("POST /sessions/{sessionKey}/send-group-media", s.withHMACMaxBytes(mediaMaxBodyBytes, s.handleSendGroupMedia))

	return mux
}

// envelope — bentuk dasar {success, message, data, meta} yang selalu ada,
// PERSIS App\Http\Controllers\Concerns\ApiResponds (Laravel) dan
// whatsapp-gateway/index.js (Node) lama. Field tambahan level-teratas
// (sessions/qr_code_data/pairing_code) di-inject manual per endpoint lewat
// map, bukan struct tetap — supaya persis "sibling dari data", bukan
// nested di dalamnya.
func writeEnvelope(w http.ResponseWriter, status int, success bool, message string, extra map[string]interface{}) {
	body := map[string]interface{}{
		"success": success,
		"message": message,
		"data":    nil,
		"meta":    map[string]interface{}{},
	}

	for k, v := range extra {
		body[k] = v
	}

	w.Header().Set("Content-Type", "application/json")
	w.WriteHeader(status)
	_ = json.NewEncoder(w).Encode(body)
}

func (s *Server) withHMAC(next http.HandlerFunc) http.HandlerFunc {
	return func(w http.ResponseWriter, r *http.Request) {
		rawBody, err := io.ReadAll(r.Body)
		if err != nil {
			writeEnvelope(w, http.StatusBadRequest, false, "Failed to read request body", nil)

			return
		}
		r.Body.Close()

		signature := r.Header.Get("X-Whatsapp-Signature")
		timestamp := r.Header.Get("X-Whatsapp-Timestamp")

		if !hmacsig.Verify(s.hmacSecret, string(rawBody), signature, timestamp) {
			slog.Warn("rejected request with invalid/missing HMAC signature", "path", r.URL.Path)
			writeEnvelope(w, http.StatusUnauthorized, false, "Invalid signature", nil)

			return
		}

		// Simpan body yang sudah dibaca supaya handler berikutnya masih
		// bisa decode JSON darinya (io.ReadAll di atas sudah mengonsumsi
		// r.Body sekali).
		r.Body = io.NopCloser(bytes.NewReader(rawBody))

		next(w, r)
	}
}

// withHMACMaxBytes — sama seperti withHMAC TAPI membatasi ukuran body lebih
// dulu (http.MaxBytesReader). Khusus rute media; rute lain tetap pakai
// withHMAC tanpa batas eksplisit (perilaku lama tidak berubah).
func (s *Server) withHMACMaxBytes(limit int64, next http.HandlerFunc) http.HandlerFunc {
	return func(w http.ResponseWriter, r *http.Request) {
		r.Body = http.MaxBytesReader(w, r.Body, limit)

		rawBody, err := io.ReadAll(r.Body)
		if err != nil {
			// MaxBytesReader mengembalikan error saat melebihi batas.
			writeEnvelope(w, http.StatusRequestEntityTooLarge, false, "Request body too large", nil)

			return
		}
		r.Body.Close()

		signature := r.Header.Get("X-Whatsapp-Signature")
		timestamp := r.Header.Get("X-Whatsapp-Timestamp")

		if !hmacsig.Verify(s.hmacSecret, string(rawBody), signature, timestamp) {
			slog.Warn("rejected media request with invalid/missing HMAC signature", "path", r.URL.Path)
			writeEnvelope(w, http.StatusUnauthorized, false, "Invalid signature", nil)

			return
		}

		r.Body = io.NopCloser(bytes.NewReader(rawBody))

		next(w, r)
	}
}

type sendMediaRequest struct {
	PhoneNumber string `json:"phone_number"`
	GroupJID    string `json:"group_jid"`
	Caption     string `json:"caption"`
	Mime        string `json:"mime"`
	Filename    string `json:"filename"`
	Base64      string `json:"base64"`
}

// validateMedia — validasi bersama kedua handler media. Mengembalikan byte
// ter-decode + filename tersanitasi + pesan error (string kosong = lolos).
// JANGAN pernah memasukkan isi file/base64 ke log atau pesan error.
func validateMedia(req sendMediaRequest) (data []byte, filename string, errMsg string) {
	if !mediaMimeWhitelist[req.Mime] {
		return nil, "", "mime not allowed"
	}

	if req.Base64 == "" {
		return nil, "", "base64 is required"
	}

	decoded, err := base64.StdEncoding.DecodeString(req.Base64)
	if err != nil {
		return nil, "", "base64 is invalid"
	}

	if len(decoded) == 0 {
		return nil, "", "decoded file is empty"
	}

	if len(decoded) > mediaMaxDecodedBytes {
		return nil, "", "decoded file exceeds size limit"
	}

	if utf8.RuneCountInString(req.Caption) > mediaMaxCaptionChars {
		return nil, "", "caption too long"
	}

	// Sanitasi filename: HANYA nama file, tanpa komponen path. Tolak kalau
	// mengandung pemisah path atau menjadi "."/".."/"" setelah Base.
	name := req.Filename
	if name == "" {
		name = "file"
	}
	if strings.ContainsAny(name, "/\\") {
		return nil, "", "filename must not contain a path"
	}
	base := filepath.Base(name)
	if base == "." || base == ".." || base == "" {
		return nil, "", "filename is invalid"
	}

	return decoded, base, ""
}

func (s *Server) handleSendMedia(w http.ResponseWriter, r *http.Request) {
	key := r.PathValue("sessionKey")

	var req sendMediaRequest
	if err := json.NewDecoder(r.Body).Decode(&req); err != nil || req.PhoneNumber == "" {
		writeEnvelope(w, http.StatusUnprocessableEntity, false, "phone_number, mime and base64 are required", nil)

		return
	}

	data, filename, errMsg := validateMedia(req)
	if errMsg != "" {
		writeEnvelope(w, http.StatusUnprocessableEntity, false, errMsg, nil)

		return
	}

	if err := s.manager.SendMedia(key, req.PhoneNumber, req.Caption, req.Mime, filename, data); err != nil {
		slog.Error("failed to send media", "sessionKey", key, "mime", req.Mime, "bytes", len(data), "err", err)
		writeEnvelope(w, http.StatusBadGateway, false, err.Error(), nil)

		return
	}

	writeEnvelope(w, http.StatusOK, true, "Sent", nil)
}

func (s *Server) handleSendGroupMedia(w http.ResponseWriter, r *http.Request) {
	key := r.PathValue("sessionKey")

	var req sendMediaRequest
	if err := json.NewDecoder(r.Body).Decode(&req); err != nil || req.GroupJID == "" {
		writeEnvelope(w, http.StatusUnprocessableEntity, false, "group_jid, mime and base64 are required", nil)

		return
	}

	data, filename, errMsg := validateMedia(req)
	if errMsg != "" {
		writeEnvelope(w, http.StatusUnprocessableEntity, false, errMsg, nil)

		return
	}

	if err := s.manager.SendGroupMedia(key, req.GroupJID, req.Caption, req.Mime, filename, data); err != nil {
		slog.Error("failed to send group media", "sessionKey", key, "groupJid", req.GroupJID, "mime", req.Mime, "bytes", len(data), "err", err)

		extra := map[string]interface{}{}
		if session.IsPermanentGroupSendError(err) {
			extra["permanent"] = true
		}

		writeEnvelope(w, http.StatusBadGateway, false, err.Error(), extra)

		return
	}

	writeEnvelope(w, http.StatusOK, true, "Sent", nil)
}

type groupAllowlistRequest struct {
	JIDs []string `json:"jids"`
}

// handleSetGroupAllowlist — v0.10.3. Ganti SELURUH allowlist JID grup inbound.
// Global (tidak per-sesi): JID grup unik lintas sesi. Laravel memanggil ini saat
// pengaturan outage berubah + command sinkron berkala.
func (s *Server) handleSetGroupAllowlist(w http.ResponseWriter, r *http.Request) {
	var req groupAllowlistRequest
	if err := json.NewDecoder(r.Body).Decode(&req); err != nil {
		writeEnvelope(w, http.StatusUnprocessableEntity, false, "jids array is required", nil)

		return
	}

	if err := s.manager.ReplaceGroupAllowlist(r.Context(), req.JIDs); err != nil {
		slog.Error("failed to set group inbound allowlist", "err", err)
		writeEnvelope(w, http.StatusInternalServerError, false, err.Error(), nil)

		return
	}

	writeEnvelope(w, http.StatusOK, true, "OK", map[string]interface{}{"count": len(req.JIDs)})
}

type sendGroupPollRequest struct {
	GroupJID        string   `json:"group_jid"`
	Question        string   `json:"question"`
	Options         []string `json:"options"`
	SelectableCount int      `json:"selectable_count"`
}

// handleSendGroupPoll — v0.10.3. Kirim poll ke grup, kembalikan poll_message_id
// (level teratas, sibling "data" — pola sama "pairing_code"/"groups"). Minimal 2
// opsi. selectable_count default 1 (pilih satu).
func (s *Server) handleSendGroupPoll(w http.ResponseWriter, r *http.Request) {
	key := r.PathValue("sessionKey")

	var req sendGroupPollRequest
	if err := json.NewDecoder(r.Body).Decode(&req); err != nil || req.GroupJID == "" || req.Question == "" || len(req.Options) < 2 {
		writeEnvelope(w, http.StatusUnprocessableEntity, false, "group_jid, question and at least 2 options are required", nil)

		return
	}

	selectable := req.SelectableCount
	if selectable <= 0 {
		selectable = 1
	}

	pollID, err := s.manager.SendGroupPoll(key, req.GroupJID, req.Question, req.Options, selectable)
	if err != nil {
		slog.Error("failed to send group poll", "sessionKey", key, "groupJid", req.GroupJID, "err", err)

		extra := map[string]interface{}{}
		if session.IsPermanentGroupSendError(err) {
			extra["permanent"] = true
		}

		writeEnvelope(w, http.StatusBadGateway, false, err.Error(), extra)

		return
	}

	writeEnvelope(w, http.StatusOK, true, "Sent", map[string]interface{}{"poll_message_id": pollID})
}

func (s *Server) handleListSessions(w http.ResponseWriter, _ *http.Request) {
	writeEnvelope(w, http.StatusOK, true, "OK", map[string]interface{}{
		"sessions": s.manager.ListStates(),
	})
}

func (s *Server) handleHealth(w http.ResponseWriter, r *http.Request) {
	key := r.PathValue("sessionKey")

	state, ok := s.manager.GetState(key)
	if !ok {
		// Node mengembalikan getState() apa adanya (bisa undefined/null)
		// dengan tetap HTTP 200 — dipertahankan sama persis, endpoint ini
		// toh tidak punya caller Laravel aktif (lihat docs/whatsapp-
		// gateway-api-surface.md bagian 5).
		writeEnvelope(w, http.StatusOK, true, "OK", map[string]interface{}{"data": nil})

		return
	}

	writeEnvelope(w, http.StatusOK, true, "OK", map[string]interface{}{"data": state})
}

func (s *Server) handleQR(w http.ResponseWriter, r *http.Request) {
	key := r.PathValue("sessionKey")

	qrCodeData, err := s.manager.GetOrRefreshQR(key)
	if err != nil {
		slog.Error("failed to get/refresh QR", "sessionKey", key, "err", err)
		writeEnvelope(w, http.StatusInternalServerError, false, err.Error(), nil)

		return
	}

	writeEnvelope(w, http.StatusOK, true, "OK", map[string]interface{}{"qr_code_data": qrCodeData})
}

func (s *Server) handleLogout(w http.ResponseWriter, r *http.Request) {
	key := r.PathValue("sessionKey")

	if err := s.manager.Logout(key); err != nil {
		slog.Error("failed to logout session", "sessionKey", key, "err", err)
		writeEnvelope(w, http.StatusInternalServerError, false, err.Error(), nil)

		return
	}

	writeEnvelope(w, http.StatusOK, true, "Logged out", nil)
}

type pairRequest struct {
	PhoneNumber string `json:"phone_number"`
}

func (s *Server) handlePair(w http.ResponseWriter, r *http.Request) {
	key := r.PathValue("sessionKey")

	var req pairRequest
	if err := json.NewDecoder(r.Body).Decode(&req); err != nil || req.PhoneNumber == "" {
		writeEnvelope(w, http.StatusUnprocessableEntity, false, "phone_number is required", nil)

		return
	}

	code, err := s.manager.RequestPairingCode(key, req.PhoneNumber)
	if err != nil {
		slog.Error("failed to request pairing code", "sessionKey", key, "err", err)
		writeEnvelope(w, http.StatusInternalServerError, false, err.Error(), nil)

		return
	}

	writeEnvelope(w, http.StatusOK, true, "OK", map[string]interface{}{"pairing_code": code})
}

type sendRequest struct {
	PhoneNumber string `json:"phone_number"`
	Message     string `json:"message"`
}

func (s *Server) handleSend(w http.ResponseWriter, r *http.Request) {
	key := r.PathValue("sessionKey")

	var req sendRequest
	if err := json.NewDecoder(r.Body).Decode(&req); err != nil || req.PhoneNumber == "" || req.Message == "" {
		writeEnvelope(w, http.StatusUnprocessableEntity, false, "phone_number and message are required", nil)

		return
	}

	if err := s.manager.SendMessage(key, req.PhoneNumber, req.Message); err != nil {
		slog.Error("failed to send message", "sessionKey", key, "err", err)
		// 502, BUKAN 500 — beda sengaja dari kegagalan QR/pairing, persis
		// index.js Node (bedakan "gateway itu sendiri error" vs "pesan
		// spesifik ini gagal dikirim").
		writeEnvelope(w, http.StatusBadGateway, false, err.Error(), nil)

		return
	}

	writeEnvelope(w, http.StatusOK, true, "Sent", nil)
}

// handleListGroups — v0.26.4. Daftar SEMUA grup yang bot session ini sudah
// jadi anggota, apa adanya (lihat docblock Manager.ListGroups()). Field
// "groups" di level teratas, sibling dari "data" — pola sama persis
// "sessions"/"qr_code_data"/"pairing_code" di endpoint lain.
func (s *Server) handleListGroups(w http.ResponseWriter, r *http.Request) {
	key := r.PathValue("sessionKey")

	groups, err := s.manager.ListGroups(key)
	if err != nil {
		slog.Error("failed to list groups", "sessionKey", key, "err", err)
		writeEnvelope(w, http.StatusInternalServerError, false, err.Error(), nil)

		return
	}

	writeEnvelope(w, http.StatusOK, true, "OK", map[string]interface{}{"groups": groups})
}

// handleGroupParticipants — v0.10.7. Peserta sebuah grup via ?group_jid=...
func (s *Server) handleGroupParticipants(w http.ResponseWriter, r *http.Request) {
	key := r.PathValue("sessionKey")
	groupJID := r.URL.Query().Get("group_jid")
	if groupJID == "" {
		writeEnvelope(w, http.StatusUnprocessableEntity, false, "group_jid is required", nil)

		return
	}

	participants, err := s.manager.GroupParticipants(key, groupJID)
	if err != nil {
		slog.Error("failed to get group participants", "sessionKey", key, "groupJid", groupJID, "err", err)
		writeEnvelope(w, http.StatusBadGateway, false, err.Error(), nil)

		return
	}

	writeEnvelope(w, http.StatusOK, true, "OK", map[string]interface{}{"participants": participants})
}

type sendGroupRequest struct {
	GroupJID string `json:"group_jid"`
	Message  string `json:"message"`
	// v0.10.7 — reply (quote) + @mention opsional. Kosong → pesan polos.
	QuotedMessageID   string   `json:"quoted_message_id"`
	QuotedParticipant string   `json:"quoted_participant"`
	QuotedText        string   `json:"quoted_text"`
	MentionedPhones   []string `json:"mentioned_phones"`
}

// handleSendGroup — v0.26.4. Endpoint TERPISAH dari handleSend (bukan
// field opsional tambahan di sendRequest) — "1 endpoint = 1 tanggung
// jawab jelas", konsisten gaya endpoint lain di file ini. Validasi
// bentuk JID grup (types.ParseJID + guard Server="g.us") terjadi DI
// Manager.SendGroupMessage(), bukan di sini — handler HTTP ini murni
// decode+dispatch, sama pembagian tanggung jawab dengan handleSend.
func (s *Server) handleSendGroup(w http.ResponseWriter, r *http.Request) {
	key := r.PathValue("sessionKey")

	var req sendGroupRequest
	if err := json.NewDecoder(r.Body).Decode(&req); err != nil || req.GroupJID == "" || req.Message == "" {
		writeEnvelope(w, http.StatusUnprocessableEntity, false, "group_jid and message are required", nil)

		return
	}

	var opts *session.GroupSendOptions
	if req.QuotedMessageID != "" || len(req.MentionedPhones) > 0 {
		opts = &session.GroupSendOptions{
			QuotedMessageID:   req.QuotedMessageID,
			QuotedParticipant: req.QuotedParticipant,
			QuotedText:        req.QuotedText,
			MentionedPhones:   req.MentionedPhones,
		}
	}

	messageID, err := s.manager.SendGroupMessage(key, req.GroupJID, req.Message, opts)
	if err != nil {
		slog.Error("failed to send group message", "sessionKey", key, "groupJid", req.GroupJID, "err", err)

		// "permanent": true — hasil pembacaan langsung source whatsmeow
		// (lihat docblock session.IsPermanentGroupSendError()), BUKAN
		// ditebak dari pesan error. Dipakai Laravel untuk memutuskan
		// retry berulang atau langsung menyerah (bot bukan anggota grup
		// itu lagi — mengulang tidak akan pernah berhasil sendiri).
		extra := map[string]interface{}{}
		if session.IsPermanentGroupSendError(err) {
			extra["permanent"] = true
		}

		// 502, BUKAN 500 — sama alasan persis handleSend: bedakan "gateway
		// itu sendiri error" vs "pesan spesifik ini gagal dikirim".
		writeEnvelope(w, http.StatusBadGateway, false, err.Error(), extra)

		return
	}

	// v0.10.7 — message_id dikembalikan supaya Laravel bisa menyimpan
	// gateway_message_id (induk reply-threading tiket/alert).
	writeEnvelope(w, http.StatusOK, true, "Sent", map[string]interface{}{"message_id": messageID})
}
