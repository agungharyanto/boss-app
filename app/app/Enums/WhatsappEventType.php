<?php

namespace App\Enums;

enum WhatsappEventType: string
{
    case InvoiceDueReminder = 'invoice_due_reminder';
    case PaymentReceived = 'payment_received';
    case CustomerRegistered = 'customer_registered';
    case CustomerSuspendedReminder = 'customer_suspended_reminder';

    /**
     * v0.9.6 — kode OTP verifikasi aksi Referrer (mis. mencatat titip
     * pembayaran lewat Portal Referrer). BEDA dari 4 event lain: penerimanya
     * REFERRER (`referrers.phone`), bukan pelanggan — dikirim lewat jalur
     * WhatsappGatewayService::buildAndQueueForReferrer(), bukan
     * buildAndQueue() yang terikat Customer. Explicit permission dari Agung
     * saat sprint v0.9.6 (event type ke-5 pertama sejak topologi 4-tipe
     * dikunci di v0.4.0).
     */
    case ReferrerActionOtp = 'referrer_action_otp';

    /**
     * 2026-09-15 — dikirim ke NOMOR WA FISIK itu sendiri (bukan Customer/
     * Referrer/Technician), lewat SESSION LAMA yang masih aktif, saat
     * WhatsappSessionService::applyStatus() menolak percobaan pairing
     * kedua nomor yang sama ke session BOSS App lain. Penerima non-entitas
     * seperti ReferrerActionOtp — reuse WhatsappGatewayService::
     * buildAndQueueForRecipient(), TAPI dengan $resellerId eksplisit
     * (session LAMA milik reseller mana pun, BUKAN selalu 'direct' seperti
     * ReferrerActionOtp) supaya pesan genuinely terkirim lewat WhatsApp
     * yang benar-benar masih terhubung ke nomor itu.
     */
    case DuplicateSessionAttempt = 'duplicate_session_attempt';

    /**
     * v0.13.3 — pesan masuk dari nomor yang TERAUTORISASI sebagai teknisi
     * dengan WorkOrder aktif (`WhatsappTechnicianAuthService::
     * resolveAuthorizedTechnicianForActiveWorkOrder()`), TAPI belum ada
     * state percakapan aktif untuk nomor itu — business logic PSB
     * sesungguhnya belum ada (v0.13.4), jadi sengaja dibalas pesan
     * "fitur sedang dikembangkan", BUKAN disamakan dengan fallback
     * generik pesan tak dikenali (penerimanya JELAS teknisi sah, cuma
     * fiturnya belum siap — beda pesan dari "kamu siapa").
     */
    case TechnicianFeaturePending = 'technician_feature_pending';

    /**
     * v0.13.3 — fallback pesan masuk yang TIDAK match state percakapan
     * aktif manapun DAN TIDAK match otorisasi teknisi manapun. Satu-
     * satunya "saya tidak tahu harus ngapain dengan pesan ini" generik di
     * modul WhatsApp 2-Arah — dikirim lewat sesi "direct" selalu (bukan
     * konteks reseller tertentu, karena tidak ada entitas yang dikenali
     * sama sekali dari pesan ini).
     */
    case UnrecognizedMessageFallback = 'unrecognized_message_fallback';

    /**
     * v0.22.4 — pesan 1 dari 2 saat `StaffService::create()` berhasil:
     * teks penjelasan ("ini password login kamu"). Template BIASA (bisa
     * diedit admin lewat UI Template WA, seperti event type lain) —
     * dikirim lewat `WhatsappGatewayService::buildAndQueueForRecipient()`
     * SEPERTI BIASA. Pasangan `StaffInitialPasswordValue` di bawah adalah
     * pesan ke-2, SENGAJA event type TERPISAH (bukan digabung 1 pesan)
     * karena `buildAndQueueForRecipient()` cuma resolve SATU template per
     * event type per panggilan — 2 pesan = 2 event type.
     */
    case StaffInitialPasswordNotice = 'staff_initial_password_notice';

    /**
     * v0.22.4 — pesan 2 dari 2: password POLOS itu sendiri, tanpa
     * karakter/format apa pun menempel (biar gampang tap-hold copy di WA),
     * dikirim SEGERA setelah `StaffInitialPasswordNotice`. SENGAJA TIDAK
     * pernah melalui `WhatsappTemplateService::resolve()`/`render()` —
     * `WhatsappMessageLog` untuk event ini dibuat manual dengan
     * `template_id = null` + `rendered_content = $password` mentah
     * langsung di kode (`StaffService::sendInitialPasswordMessages()`) —
     * satu-satunya cara MENJAMIN SECARA STRUKTURAL isi pesan ini tetap
     * polos, karena kalau lewat template yang bisa diedit admin lewat UI
     * Template WA, tidak ada jaminan admin tidak menambah teks lain di
     * sekitar `{password}`. Konsekuensi: event type ini TIDAK PERNAH
     * muncul sebagai opsi yang bisa diedit di halaman Template WA (lihat
     * `WhatsappTemplateService`/seeder — sengaja tidak di-seed template
     * apa pun untuknya).
     */
    case StaffInitialPasswordValue = 'staff_initial_password_value';

    /**
     * v0.26.3 — WO "dispatch" (siap dikerjakan) ATAU reminder H+ untuk WO
     * yang belum selesai. Penerima: TEKNISI (`technicians.phone`), bukan
     * Customer/Referrer — dikirim lewat `WhatsappGatewayService::
     * buildAndQueueForRecipient()` seperti biasa (bukan jalur `Referrer`).
     *
     * SATU event type mencakup DUA situasi (dispatch awal vs reminder) —
     * `WhatsappTemplateService::resolve()` cuma resolve 1 template per
     * event_type, tidak ada sub-varian bawaan, jadi bedanya dituangkan
     * lewat variabel `{status_notice}` (isi beda tergantung `$isReminder`
     * di `WorkOrderDispatchService`), bukan 2 template terpisah — lihat
     * `WhatsappMessageTemplateSeeder`'s own default content.
     *
     * BROADCAST, bukan ke 1 penerima — keputusan Agung eksplisit
     * (decision-gate v0.26.3): WA japri dikirim ke SEMUA teknisi aktif
     * tenant terkait saat dispatch awal (siapa cepat dia dapat — assign
     * manual di /work-orders murni tracking, bukan penentu siapa dapat
     * notifikasi). Untuk reminder: kalau `technician_id` sudah terisi
     * (assign manual sudah terjadi), kirim CUMA ke teknisi itu; kalau
     * belum, broadcast lagi ke semua teknisi aktif — lihat
     * `WorkOrderDispatchService::notifyTechnicians()`.
     *
     * Kirim ke GRUP WA tetap placeholder (`Log::info()` TODO(v0.26.4)) —
     * `whatsapp-gateway/` (Go/whatsmeow) belum punya kapabilitas kirim ke
     * JID grup (`@g.us`) sama sekali, di luar scope v0.26.3.
     */
    case WorkOrderDispatched = 'work_order_dispatched';

    /**
     * v0.13.4.1 amendment — reminder H+ untuk WO yang SUDAH diklaim via
     * signed-link (`work_orders.claimed_at` terisi) tapi belum selesai.
     * GENUINELY event type TERPISAH dari WorkOrderDispatched di atas —
     * bukan variabel `{status_notice}` beda seperti dispatch-vs-reminder
     * biasa — supaya admin/reseller bisa mengedit teks varian ini secara
     * independen lewat UI Template WA (keputusan Agung eksplisit saat
     * kickoff sub-versi ini, lihat WorkOrderDispatchService's own
     * docblock). Penerima: teknisi yang GENUINELY klaim WO ini
     * (`claimed_by_technician_id`), bukan broadcast ke semua teknisi
     * aktif — WO ini sudah bukan "up for grabs" lagi.
     *
     * TIDAK PERNAH membawa `{claim_link}` — link klaim sudah tidak
     * relevan begitu WO diklaim, dan link LANJUT AKTIVASI belum ada
     * (nyusul v0.13.4.2). TODO(v0.13.4.2): begitu link aktivasi ada,
     * tambahkan variabelnya ke sini supaya reminder ini kembali membawa
     * aksi konkret, bukan cuma info status.
     */
    case WorkOrderClaimedReminder = 'work_order_claimed_reminder';

    /**
     * v0.13.4.2.2 (disetujui Agung 2026-10-26) — dikirim ke teknisi PENGKLAIM
     * segera setelah klaim WO sukses (`WorkOrderClaimService::submit()`),
     * membawa `{activation_link}` (signed-link `work-orders.activate.show`,
     * unik per teknisi, berlaku 2 hari) untuk lanjut ke form AKTIVASI
     * pelanggan. Variabel: `{technician_name}` `{customer_name}`
     * `{work_order_id}` `{activation_link}`. Kegagalan kirim WA TIDAK pernah
     * menggagalkan klaim (hanya di-log). Satu pesan per klaim sukses.
     */
    case WorkOrderActivationReady = 'work_order_activation_ready';

    /**
     * v0.13.4.3.2 — dikirim ke GRUP WA teknisi saat Work Order berstatus
     * Completed: 1 pesan teks ringkasan lalu 6 foto berurutan (via pipeline
     * media v0.13.5.1). Variabel teks: `{technician_name}` `{customer_name}`
     * `{customer_cid}` `{work_order_id}` `{ssid}` `{service_type}` + baris
     * "Password WiFi: ****" LITERAL (password TIDAK PERNAH dikirim/di-log).
     * Best-effort: kegagalan WA tidak pernah memblokir penutupan WO
     * (dipicu lewat DB::afterCommit + try/catch di WorkOrderService::complete()).
     */
    case WorkOrderCompleted = 'work_order_completed';

    /**
     * v0.13.5.3 — "Tagihan terbit" + LAMPIRAN PDF invoice, dikirim ke
     * PELANGGAN. Pada sub-versi ini HANYA dipicu MANUAL oleh admin
     * (InvoicePdfSendService::sendManually) — kirim OTOMATIS saat invoice
     * terbit adalah v0.13.5.3.1 terpisah (belum dibangun; JANGAN tambah
     * sweep/command/hook sinkron di sini — burst ~308 invoice tengah malam
     * sekitar tgl 24/25, lihat CLAUDE.md).
     *
     * BEDA dari 4 event pelanggan lama: kirim manual SENGAJA MELEWATI saklar
     * `customer_auto_notify_enabled` (saklar itu hanya untuk kiriman
     * OTOMATIS). Bypass ditegakkan lewat `InvoiceSendContext` yang HANYA
     * dibangun `InvoicePdfSendService` — semua pemanggil otomatis tetap
     * ber-guard (lihat `WhatsappGatewayService::buildAndQueue()` + test
     * arsitektur). Variabel teks: `{customer_name}` `{invoice_number}`
     * `{package_name}` `{total_amount}` `{due_date}` `{period}`
     * `{cs_number}` `{company_name}` (TANPA `{payment_link}` — Xendit
     * mati/sandbox; kalau variabelnya ada, dirender kosong tanpa memblokir).
     */
    case InvoiceIssued = 'invoice_issued';

    /**
     * v0.13.4.2.3 — notifikasi ke GRUP/admin (BUKAN pelanggan) saat pemicu
     * OMCI/ZTP saat aktivasi GAGAL (ONU tak ditemukan/ganda, OLT tak terjangkau,
     * tahap provision gagal). Dirutekan lewat WhatsappGroupRouter (kategori di
     * WhatsappGroupCategory) — TIDAK melewati saklar notifikasi pelanggan.
     * Variabel: `{work_order_id}` `{customer_name}` `{cid}` `{onu_sn}`
     * `{olt_name}` `{stage}` `{reason}` `{status_link}`.
     */
    case OnuProvisioningFailed = 'onu_provisioning_failed';

    /**
     * v0.10.3 — alert insiden gangguan MASSAL (vlan/odp/nas/area_unknown) ke
     * GRUP teknisi, beserta seluruh percakapan 2 arah (poll "ada pekerjaan?",
     * pengingat T-5 ETA, peringatan "masih N down", pesan pulih). Dirutekan
     * lewat WhatsappGroupRouter::resolveStrict (WAJIB route eksplisit — TIDAK
     * fallback ke grup Support default). TIDAK melewati CustomerAutoSendGate
     * (buildAndQueueForGroup). Template `outage_group_alert` sebagai pembungkus
     * yang bisa diedit admin ({outage_message}); teks per tahap disusun
     * OutageGroupConversationService. Satu-satunya event type grup baru yang
     * diizinkan di sub-versi ini (notifikasi pelanggan = v0.10.4).
     */
    case OutageGroupAlert = 'outage_group_alert';

    /**
     * v0.10.4 — notifikasi SATU ARAH ke PELANGGAN terdampak insiden MASSAL yang
     * dijawab teknisi YA: perbaikan + ETA (started), update ETA diperpanjang
     * (updated), selesai saat pulih (resolved). Penerima: pelanggan
     * (`customers.phone_number`). Dirutekan lewat "jalur pelanggan"
     * (WhatsappGatewayService), TAPI sebagai KELAS URGENT: gerbang
     * CustomerAutoSendGate melewati cek jendela jam + plafon gabungan + slot
     * batch (dikirim jam berapa pun), namun TETAP patuh saklar utama/opt-out/
     * pemutus/sesi/template/Mode Uji. SENGAJA TIDAK masuk autoEvents() → tidak
     * menghitung plafon gabungan maupun pemutus invoice. Template
     * `outage_customer_notice` = pembungkus {outage_message} (teks per tahap
     * disusun OutageCustomerNotifier dari outage_settings). Mode uji: insiden
     * TEST → kirim sungguhan ke nomor uji lewat konteks kirim uji (bypass
     * gerbang, pola yang sama dengan kirim manual PDF invoice); insiden nyata →
     * dicatat "simulated" tanpa kirim. Pertanyaan ke pelanggan + tiket = v0.10.5.
     * Satu-satunya event type pelanggan baru yang diizinkan di sub-versi ini.
     */
    case OutageCustomerNotice = 'outage_customer_notice';

    /**
     * v0.10.4 (perbaikan) — tahap UPDATED (estimasi ETA diperbarui) dan RESOLVED
     * (perbaikan selesai) notifikasi gangguan ke pelanggan. Dipisah jadi event
     * sendiri (keputusan Agung) supaya teks tiap tahap dikelola di halaman
     * Template WA Gateway seperti event pelanggan lain. Keduanya di luar
     * autoEvents() (kelas urgent, sama OutageCustomerNotice). Variabel disuplai
     * OutageCustomerNotifier: {customer_name} {region} {eta} {company_name}
     * {cs_number} (resolved tanpa {eta}).
     */
    case OutageCustomerNoticeUpdated = 'outage_customer_notice_updated';

    case OutageCustomerNoticeResolved = 'outage_customer_notice_resolved';

    /**
     * v0.10.5 — pertanyaan DUA ARAH ke PELANGGAN terdampak gangguan (balas angka
     * 1-4): 1 listrik padam, 2 modem dimatikan sebentar, 3 dimatikan lebih lama,
     * 4 tidak tahu. Penerima: pelanggan. Dikirim lewat jalur yang SAMA dengan
     * OutageCustomerNotice (WhatsappGatewayService::queueOutageCustomerNotice,
     * KELAS URGENT: lewati jendela + plafon + slot batch; tetap patuh saklar/
     * opt-out/pemutus/sesi/template/Mode Uji). SENGAJA di luar autoEvents() →
     * tak menghitung plafon/pemutus invoice. Mode uji: insiden nyata dicatat
     * 'simulated' (nol kirim, nol percakapan aktif); insiden TEST → kirim
     * sungguhan ke nomor uji (konteks kirim uji, maks 1 pertanyaan per insiden
     * TEST). Balasan diproses OutageCustomerConversationService. Teks di
     * Template WA Gateway (grup "Gangguan").
     *   {customer_name} {down_at} {company_name} {cs_number}
     */
    case OutageCustomerInquiry = 'outage_customer_inquiry';

    /**
     * v0.10.5 — konfirmasi atas jawaban pelanggan (1/2/3/4/durasi). Variabel
     * {jawaban} + {tindak_lanjut} disusun OutageCustomerConversationService
     * (termasuk {incident_code}/{eta} yang sudah dirender ke dalam {tindak_lanjut}).
     *   {customer_name} {jawaban} {tindak_lanjut} {company_name} {cs_number}
     */
    case OutageCustomerInquiryAck = 'outage_customer_inquiry_ack';

    /**
     * v0.10.5 — tanya ulang saat ETA "modem sengaja dimatikan" tiba tapi masih
     * terputus: "apakah modem sudah dinyalakan? 1 sudah / 2 belum".
     *   {customer_name} {company_name}
     */
    case OutageCustomerInquiryFollowup = 'outage_customer_inquiry_followup';

    /**
     * v0.10.5 — koneksi pelanggan sudah normal kembali; menutup percakapan yang
     * masih terbuka bagi pelanggan yang pernah ditanya.
     *   {customer_name} {company_name} {cs_number}
     */
    case OutageCustomerInquiryClosed = 'outage_customer_inquiry_closed';

    /**
     * v0.29.3 — bot menu WhatsApp pelanggan + ganti SSID/password WiFi mandiri.
     * SEMUA teks bot = template yang bisa diedit admin di halaman Template WA
     * Gateway (grup "Bot Pelanggan"). Izin Agung eksplisit menambah event type
     * baru untuk alur ini (sesedikit mungkin, satu per LAYAR editable; bagian
     * dinamis — daftar tagihan/modem, aturan validasi — lewat variabel, bukan
     * template per-permutasi). Semua membawa {salam}/{nama}/{perusahaan}.
     *
     * Balasan bot dikirim lewat WhatsappGatewayService::buildAndQueueForRecipient()
     * (jalur balasan SOLICITED, sama seperti TechnicianFeaturePending/
     * UnrecognizedMessageFallback) — BUKAN CustomerAutoSendGate broadcast
     * (yang akan diblok saklar customer_auto_notify_enabled OFF). Keamanan
     * ganti ke daftar izin bot (WhatsappBotSetting::allows) + opt-out + sesi
     * Connected, dicek WhatsappBotService sebelum tiap kirim.
     */
    case BotMenuCustomer = 'bot_menu_customer';
    case BotMenuNew = 'bot_menu_new';
    case BotInvalidChoice = 'bot_invalid_choice';
    case BotCsHandoff = 'bot_cs_handoff';
    case BotPaymentBill = 'bot_payment_bill';
    case BotPaymentNoBill = 'bot_payment_no_bill';
    case BotPaymentProofReceived = 'bot_payment_proof_received';
    case BotWifiNoModem = 'bot_wifi_no_modem';
    case BotWifiChooseModem = 'bot_wifi_choose_modem';
    case BotWifiChooseBand = 'bot_wifi_choose_band';
    case BotWifiAskSsid = 'bot_wifi_ask_ssid';
    case BotWifiAskPassword = 'bot_wifi_ask_password';
    case BotWifiInvalidValue = 'bot_wifi_invalid_value';
    case BotWifiConfirm = 'bot_wifi_confirm';
    case BotWifiProcessing = 'bot_wifi_processing';
    case BotWifiSuccess = 'bot_wifi_success';
    case BotWifiFailed = 'bot_wifi_failed';
    case BotWifiOffline = 'bot_wifi_offline';
    case BotWifiDailyLimit = 'bot_wifi_daily_limit';
    case BotOutageDown = 'bot_outage_down';
    case BotOutageOnline = 'bot_outage_online';
    case BotNewInfoPackage = 'bot_new_info_package';
    case BotNewSubscriberAsk = 'bot_new_subscriber_ask';
    // v0.29.3 (2.5) — ringkasan ke GRUP teknisi saat ganti WiFi bot GAGAL
    // diterapkan otomatis (diteruskan via route outage_group_alert). Password
    // TIDAK ditulis di grup — hanya "lihat di BOSS" + link Detail CPE.
    case BotWifiManualHandoff = 'bot_wifi_manual_handoff';

    public function label(): string
    {
        return match ($this) {
            self::InvoiceDueReminder => 'Pengingat Jatuh Tempo Invoice',
            self::PaymentReceived => 'Pembayaran Diterima',
            self::CustomerRegistered => 'Pelanggan Terdaftar',
            self::CustomerSuspendedReminder => 'Pengingat Pelanggan Suspend',
            self::ReferrerActionOtp => 'Kode OTP Aksi Referrer',
            self::DuplicateSessionAttempt => 'Percobaan Pairing Sesi Duplikat',
            self::TechnicianFeaturePending => 'Fitur Teknisi Belum Tersedia',
            self::UnrecognizedMessageFallback => 'Fallback Pesan Tidak Dikenali',
            self::StaffInitialPasswordNotice => 'Password Awal Staff — Pengantar',
            self::StaffInitialPasswordValue => 'Password Awal Staff — Nilai Password',
            self::WorkOrderDispatched => 'Work Order Dispatch/Reminder Teknisi',
            self::WorkOrderClaimedReminder => 'Work Order Reminder (Sudah Diklaim)',
            self::WorkOrderActivationReady => 'Work Order Siap Aktivasi (Link Aktivasi)',
            self::WorkOrderCompleted => 'Work Order Selesai (Grup + Foto)',
            self::InvoiceIssued => 'Tagihan Terbit (PDF ke Pelanggan)',
            self::OnuProvisioningFailed => 'Provisioning OLT/ONU Gagal (Grup/Admin)',
            self::OutageGroupAlert => 'Gangguan Massal (Grup Teknisi)',
            self::OutageCustomerNotice => 'Gangguan — Perbaikan dimulai',
            self::OutageCustomerNoticeUpdated => 'Gangguan — Estimasi diperbarui',
            self::OutageCustomerNoticeResolved => 'Gangguan — Perbaikan selesai',
            self::OutageCustomerInquiry => 'Gangguan — Pertanyaan ke pelanggan',
            self::OutageCustomerInquiryAck => 'Gangguan — Konfirmasi jawaban',
            self::OutageCustomerInquiryFollowup => 'Gangguan — Tanya ulang (modem dinyalakan?)',
            self::OutageCustomerInquiryClosed => 'Gangguan — Koneksi normal kembali',
            self::BotMenuCustomer => 'Bot — Menu Pelanggan',
            self::BotMenuNew => 'Bot — Menu Nomor Baru',
            self::BotInvalidChoice => 'Bot — Pilihan Tidak Dikenali',
            self::BotCsHandoff => 'Bot — Diserahkan ke CS',
            self::BotPaymentBill => 'Bot — Tagihan Belum Lunas',
            self::BotPaymentNoBill => 'Bot — Tidak Ada Tagihan',
            self::BotPaymentProofReceived => 'Bot — Bukti Pembayaran Diterima',
            self::BotWifiNoModem => 'Bot — WiFi: Modem Belum Terhubung',
            self::BotWifiChooseModem => 'Bot — WiFi: Pilih Modem',
            self::BotWifiChooseBand => 'Bot — WiFi: Pilih Band (2.4/5/Keduanya)',
            self::BotWifiAskSsid => 'Bot — WiFi: Minta Nama (SSID) Baru',
            self::BotWifiAskPassword => 'Bot — WiFi: Minta Password Baru',
            self::BotWifiInvalidValue => 'Bot — WiFi: Nilai Tidak Valid',
            self::BotWifiConfirm => 'Bot — WiFi: Konfirmasi Terapkan',
            self::BotWifiProcessing => 'Bot — WiFi: Sedang Diproses',
            self::BotWifiSuccess => 'Bot — WiFi: Berhasil',
            self::BotWifiFailed => 'Bot — WiFi: Gagal',
            self::BotWifiOffline => 'Bot — WiFi: Modem Offline',
            self::BotWifiDailyLimit => 'Bot — WiFi: Batas Harian',
            self::BotOutageDown => 'Bot — Internet Mati (Tiket Gangguan)',
            self::BotOutageOnline => 'Bot — Modem Terpantau Online',
            self::BotNewInfoPackage => 'Bot — Info Paket & Pemasangan Baru',
            self::BotNewSubscriberAsk => 'Bot — Nomor Baru: Minta Data Pelanggan',
            self::BotWifiManualHandoff => 'Bot — WiFi: Handoff Manual ke Teknisi',
        };
    }

    /**
     * v0.10.4 — kelompok tampilan di halaman Template WA Gateway. Event notif
     * gangguan ke pelanggan dikelompokkan "Gangguan"; sisanya "Umum".
     */
    public function templateGroup(): string
    {
        return match ($this) {
            self::OutageCustomerNotice,
            self::OutageCustomerNoticeUpdated,
            self::OutageCustomerNoticeResolved,
            self::OutageCustomerInquiry,
            self::OutageCustomerInquiryAck,
            self::OutageCustomerInquiryFollowup,
            self::OutageCustomerInquiryClosed => 'Gangguan',
            self::BotMenuCustomer,
            self::BotMenuNew,
            self::BotInvalidChoice,
            self::BotCsHandoff,
            self::BotPaymentBill,
            self::BotPaymentNoBill,
            self::BotPaymentProofReceived,
            self::BotWifiNoModem,
            self::BotWifiChooseModem,
            self::BotWifiChooseBand,
            self::BotWifiAskSsid,
            self::BotWifiAskPassword,
            self::BotWifiInvalidValue,
            self::BotWifiConfirm,
            self::BotWifiProcessing,
            self::BotWifiSuccess,
            self::BotWifiFailed,
            self::BotWifiOffline,
            self::BotWifiDailyLimit,
            self::BotOutageDown,
            self::BotOutageOnline,
            self::BotNewInfoPackage,
            self::BotNewSubscriberAsk,
            self::BotWifiManualHandoff => 'Bot Pelanggan',
            default => 'Umum',
        };
    }

    /**
     * v0.29.3 — event type bot WhatsApp pelanggan (grup "Bot Pelanggan").
     * Dipakai seeder + WhatsappBotService untuk memastikan template lengkap.
     *
     * @return list<self>
     */
    public static function botEvents(): array
    {
        return array_values(array_filter(
            self::cases(),
            static fn (self $e) => $e->templateGroup() === 'Bot Pelanggan',
        ));
    }

    /**
     * Placeholder yang tersedia untuk ditampilkan ke admin di editor template.
     * Fokus v0.10.4: event gangguan ke pelanggan. [] = tidak ada hint khusus.
     *
     * @return list<string>
     */
    public function templatePlaceholders(): array
    {
        return match ($this) {
            self::OutageCustomerNotice,
            self::OutageCustomerNoticeUpdated => ['{customer_name}', '{region}', '{eta}', '{company_name}', '{cs_number}'],
            self::OutageCustomerNoticeResolved => ['{customer_name}', '{region}', '{company_name}', '{cs_number}'],
            self::OutageCustomerInquiry => ['{customer_name}', '{down_at}', '{company_name}', '{cs_number}'],
            self::OutageCustomerInquiryAck => ['{customer_name}', '{jawaban}', '{tindak_lanjut}', '{company_name}', '{cs_number}'],
            self::OutageCustomerInquiryFollowup => ['{customer_name}', '{company_name}'],
            self::OutageCustomerInquiryClosed => ['{customer_name}', '{company_name}', '{cs_number}'],
            self::BotMenuCustomer => ['{salam}', '{nama}', '{perusahaan}'],
            self::BotMenuNew, self::BotNewInfoPackage, self::BotNewSubscriberAsk => ['{salam}', '{perusahaan}'],
            self::BotInvalidChoice => ['{salam}', '{nama}', '{petunjuk}'],
            self::BotCsHandoff => ['{salam}', '{nama}', '{perusahaan}', '{catatan}'],
            self::BotPaymentBill => ['{nama}', '{daftar_tagihan}', '{perusahaan}'],
            self::BotPaymentNoBill, self::BotPaymentProofReceived,
            self::BotWifiNoModem, self::BotWifiOffline,
            self::BotWifiProcessing, self::BotWifiFailed,
            self::BotWifiAskSsid, self::BotWifiAskPassword, self::BotWifiChooseBand => ['{nama}', '{perusahaan}'],
            self::BotWifiDailyLimit => ['{nama}', '{jenis}', '{batas}', '{perusahaan}'],
            self::BotWifiManualHandoff => ['{jenis}', '{band}', '{nama}', '{cid}', '{sn}', '{mac}', '{nilai_baru}', '{alasan}', '{link}'],
            self::BotWifiChooseModem => ['{nama}', '{daftar_modem}'],
            self::BotWifiInvalidValue => ['{nama}', '{aturan}'],
            self::BotWifiConfirm => ['{nama}', '{ringkasan}'],
            self::BotWifiSuccess => ['{nama}', '{hasil}', '{perusahaan}'],
            self::BotOutageDown => ['{nama}', '{kode}', '{keterangan}', '{perusahaan}'],
            self::BotOutageOnline => ['{nama}', '{saran}', '{perusahaan}'],
            default => [],
        };
    }
}
