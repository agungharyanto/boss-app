<?php

namespace Database\Seeders;

use App\Enums\WhatsappEventType;
use App\Models\Tenant;
use App\Models\WhatsappMessageTemplate;
use Illuminate\Database\Seeder;

/**
 * Seeds one default ISP-level template (reseller_id null) per event_type,
 * for every existing tenant — this is what makes
 * WhatsappTemplateService::resolve() reliably non-null for a tenant that
 * hasn't customized anything yet. firstOrCreate — safe to re-run, never
 * overwrites a template an admin has already edited.
 */
class WhatsappMessageTemplateSeeder extends Seeder
{
    /**
     * v0.13.5.4 — body bawaan invoice_issued SEBELUM {payment_instructions}
     * ditambahkan. Template tenant yang isinya PERSIS ini (belum pernah diedit
     * admin) diperbarui ke bawaan baru; selain itu dibiarkan (dilaporkan).
     */
    private const LEGACY_INVOICE_ISSUED = 'Halo {customer_name}, tagihan internet Anda sudah terbit.'.PHP_EOL.'Invoice: {invoice_number}'.PHP_EOL.'Paket: {package_name}'.PHP_EOL.'Total: {total_amount}'.PHP_EOL.'Jatuh tempo: {due_date}'.PHP_EOL.'Rincian lengkap ada pada file PDF terlampir.'.PHP_EOL.'Bantuan: CS {cs_number}'.PHP_EOL.'Terima kasih - {company_name}';

    /**
     * v0.13.5.5 (T3) — body bawaan payment_received SEBELUM ditambahkan
     * {paid_date} + menyebut lampiran kuitansi. Template tenant yang isinya
     * PERSIS ini (belum diedit admin) diperbarui ke bawaan baru; selain itu
     * dibiarkan. Sejak T3, event ini TIDAK lagi dikirim otomatis oleh markPaid()
     * — hanya dikirim MANUAL sebagai caption kuitansi (InvoicePdfSendService).
     */
    private const LEGACY_PAYMENT_RECEIVED = 'Halo {customer_name}, pembayaran invoice {invoice_number} sebesar {total_amount} telah kami terima. Terima kasih atas kepercayaan Anda — {company_name}.';

    /** v0.10.4 (perbaikan) — pembungkus lama outage_customer_notice (pra-teks-penuh). */
    private const LEGACY_OUTAGE_NOTICE = '{outage_message}';

    /**
     * v0.29.3 (perbaikan uji live) — teks bawaan LAMA bot_wifi_failed /
     * bot_wifi_daily_limit (sebelum: "teruskan ke CS" → "teruskan ke teknisi";
     * batas jadi {jenis}/{batas}). Template tenant yang isinya PERSIS ini (belum
     * diedit admin) diperbarui; yang sudah diedit dibiarkan + dilaporkan.
     */
    private const LEGACY_BOT_WIFI_FAILED = 'Mohon maaf Bapak/Ibu {nama}, perubahan WiFi belum berhasil diterapkan. Kami teruskan ke CS untuk dibantu ya 🙏 — {perusahaan}';

    private const LEGACY_BOT_WIFI_DAILY_LIMIT = 'Mohon maaf Bapak/Ibu {nama}, batas perubahan WiFi untuk hari ini sudah tercapai. Silakan coba lagi besok, atau hubungi CS jika mendesak 🙏 — {perusahaan}';

    public function run(): void
    {
        $defaults = [
            WhatsappEventType::InvoiceDueReminder->value => 'Halo {customer_name}, invoice {invoice_number} sebesar {total_amount} untuk paket {package_name} akan jatuh tempo pada {due_date}. Silakan lakukan pembayaran melalui: {payment_link}. Terima kasih — {company_name}.',
            // v0.13.5.5 (T3) — caption kuitansi MANUAL: tambah {paid_date} +
            // sebut lampiran kuitansi PDF. Tidak lagi dikirim otomatis.
            WhatsappEventType::PaymentReceived->value => 'Halo {customer_name}, pembayaran invoice {invoice_number} sebesar {total_amount} telah kami terima pada {paid_date}. Kuitansi pembayaran terlampir. Terima kasih atas kepercayaan Anda — {company_name}.',
            WhatsappEventType::CustomerRegistered->value => 'Halo {customer_name}, terima kasih telah mendaftar layanan {package_name} di {company_name}. Tim kami akan segera menghubungi Anda untuk proses instalasi.',
            WhatsappEventType::CustomerSuspendedReminder->value => 'Halo {customer_name}, layanan Anda saat ini berstatus suspend. Segera lakukan pembayaran tertunggak agar layanan dapat diaktifkan kembali. Hubungi {company_name} untuk bantuan.',
            WhatsappEventType::ReferrerActionOtp->value => 'Halo {referrer_name}, kode verifikasi Anda: *{otp_code}*. Digunakan untuk: {action_label}. Berlaku {otp_minutes} menit. JANGAN bagikan kode ini ke siapa pun — {company_name}.',
            WhatsappEventType::DuplicateSessionAttempt->value => 'Nomor WhatsApp Anda baru saja dicoba dipasang ulang di BOSS App pada akun {reseller_name} ({attempted_at}). Kalau ini bukan Anda, harap segera hubungi admin ISP Anda — {company_name}.',
            WhatsappEventType::TechnicianFeaturePending->value => 'Halo {technician_name}, terima kasih sudah menghubungi kami. Fitur untuk membantu proses pekerjaan Anda lewat WhatsApp masih dalam pengembangan — mohon lanjutkan lewat aplikasi/prosedur yang biasa dipakai untuk saat ini — {company_name}.',
            WhatsappEventType::UnrecognizedMessageFallback->value => 'Maaf, pesan Anda tidak dapat kami proses secara otomatis. Silakan hubungi Customer Service kami untuk bantuan lebih lanjut — {company_name}.',
            // v0.22.4 — StaffInitialPasswordValue SENGAJA TIDAK di-seed di
            // sini (dan tidak akan pernah) — pesan itu tidak pernah melalui
            // WhatsappTemplateService sama sekali, lihat docblock enum-nya.
            WhatsappEventType::StaffInitialPasswordNotice->value => 'Halo {recipient_name}, akun staff BOSS App Anda sudah dibuat. Password login akan dikirim di pesan berikutnya — {company_name}.',
            // v0.26.3 — {status_notice} beda isinya tergantung dispatch awal
            // vs reminder (lihat docblock WhatsappEventType::WorkOrderDispatched
            // dan WorkOrderDispatchService::notifyTechnicians()), bukan 2
            // template terpisah — resolve() cuma per event_type.
            WhatsappEventType::WorkOrderDispatched->value => 'Halo {technician_name}, {status_notice}'.PHP_EOL.'WO #{work_order_id} — {customer_name}'.PHP_EOL.'Alamat: {customer_address}'.PHP_EOL.'Layanan: {service_type}'.PHP_EOL.'Janji Kunjungan: {scheduled_at}'.PHP_EOL.'— {company_name}.',
            // v0.13.4.1 amendment — event type TERPISAH dari
            // WorkOrderDispatched, lihat docblock enum-nya. Sengaja tidak
            // menyebut {claim_link} sama sekali — link klaim sudah tidak
            // relevan untuk WO yang sudah diklaim.
            WhatsappEventType::WorkOrderClaimedReminder->value => 'Halo {technician_name}, REMINDER — WO #{work_order_id} yang sudah Anda klaim ({claimed_by_name}) untuk {customer_name} belum selesai, mohon segera ditindaklanjuti.'.PHP_EOL.'Alamat: {customer_address}'.PHP_EOL.'Layanan: {service_type}'.PHP_EOL.'Diklaim sejak: {claimed_at}'.PHP_EOL.'— {company_name}.',

            // v0.13.4.2.2 — dikirim ke teknisi pengklaim setelah klaim sukses,
            // membawa link lanjut ke form AKTIVASI pelanggan. HANYA 4 variabel
            // (lihat docblock WhatsappEventType::WorkOrderActivationReady).
            WhatsappEventType::WorkOrderActivationReady->value => 'Halo {technician_name}, WO #{work_order_id} untuk {customer_name} siap DIAKTIVASI.'.PHP_EOL.'Buka link berikut untuk mengaktifkan layanan pelanggan:'.PHP_EOL.'{activation_link}'.PHP_EOL.PHP_EOL.'Setelah instalasi & uji coba selesai, tutup Work Order lewat link berikut:'.PHP_EOL.'{close_link}',

            // v0.13.4.3.2 — pesan RINGKASAN ke grup WA teknisi saat WO selesai,
            // diikuti 6 foto berurutan (pesan terpisah, lihat
            // WorkOrderDispatchService::notifyWorkOrderCompleted). Baris
            // "Password WiFi: ****" LITERAL — password tidak pernah dikirim.
            WhatsappEventType::WorkOrderCompleted->value => 'Work Order #{work_order_id} SELESAI.'.PHP_EOL.'Teknisi: {technician_name}'.PHP_EOL.'Pelanggan: {customer_name} (CID {customer_cid})'.PHP_EOL.'Layanan: {service_type}'.PHP_EOL.'SSID WiFi: {ssid}'.PHP_EOL.'Password WiFi: ****'.PHP_EOL.'Foto dokumentasi menyusul di bawah.',

            // v0.13.5.3 — "Tagihan terbit" + lampiran PDF, dikirim MANUAL ke
            // pelanggan. TANPA {payment_link} (Xendit mati/sandbox). Caption =
            // teks ini; PDF menyusul sebagai lampiran pada pesan yang sama.
            // v0.13.5.4 — tambah baris {payment_instructions} (cara bayar ringkas).
            WhatsappEventType::InvoiceIssued->value => 'Halo {customer_name}, tagihan internet Anda sudah terbit.'.PHP_EOL.'Invoice: {invoice_number}'.PHP_EOL.'Paket: {package_name}'.PHP_EOL.'Total: {total_amount}'.PHP_EOL.'Jatuh tempo: {due_date}'.PHP_EOL.'Cara bayar: {payment_instructions}'.PHP_EOL.'Rincian lengkap ada pada file PDF terlampir.'.PHP_EOL.'Bantuan: CS {cs_number}'.PHP_EOL.'Terima kasih - {company_name}',

            // v0.13.4.2.3 — pemicu OMCI/ZTP GAGAL saat aktivasi, ke GRUP/admin
            // (bukan pelanggan). Tanpa data sensitif berlebih.
            WhatsappEventType::OnuProvisioningFailed->value => '⚠️ Provisioning OLT/ONU GAGAL (perlu cek NOC).'.PHP_EOL.'WO #{work_order_id} — {customer_name} (CID {cid})'.PHP_EOL.'ONU SN: {onu_sn}'.PHP_EOL.'OLT: {olt_name}'.PHP_EOL.'Tahap: {stage}'.PHP_EOL.'Alasan: {reason}'.PHP_EOL.'Status aktivasi: {status_link}',
            // v0.10.3 — pembungkus yang bisa diedit admin. Teks per tahap
            // (alert/konfirmasi/pengingat/pulih) disusun OutageGroupConversationService
            // lalu diisi ke {outage_message}. Admin boleh menambah header/footer
            // tetap di sekitar {outage_message} lewat UI Template WA.
            WhatsappEventType::OutageGroupAlert->value => '{outage_message}',
            // v0.10.4 (perbaikan) — notif gangguan ke pelanggan: teks lengkap
            // per tahap dikelola di halaman Template WA Gateway. Variabel
            // disuplai OutageCustomerNotifier: {customer_name} {region} {eta}
            // {company_name} {cs_number} (resolved tanpa {eta}).
            WhatsappEventType::OutageCustomerNotice->value => 'Halo {customer_name}, kami informasikan sedang ada perbaikan jaringan di area {region}, sehingga internet Anda mungkin terputus sementara.'.PHP_EOL.'Perkiraan selesai: pukul {eta}.'.PHP_EOL.'Mohon maaf atas ketidaknyamanannya 🙏'.PHP_EOL.'— {company_name} | CS {cs_number}',
            WhatsappEventType::OutageCustomerNoticeUpdated->value => 'Halo {customer_name}, perbaikan jaringan di area {region} masih berlangsung.'.PHP_EOL.'Perkiraan selesai kami perbarui menjadi pukul {eta}.'.PHP_EOL.'Terima kasih atas kesabarannya 🙏'.PHP_EOL.'— {company_name} | CS {cs_number}',
            WhatsappEventType::OutageCustomerNoticeResolved->value => 'Halo {customer_name}, perbaikan jaringan di area {region} sudah selesai ✅ dan layanan kembali normal.'.PHP_EOL.'Bila internet masih bermasalah, coba matikan modem ±1 menit lalu nyalakan kembali, atau hubungi CS {cs_number}.'.PHP_EOL.'Terima kasih — {company_name}',
            // v0.10.5 — pertanyaan dua arah ke pelanggan (balas angka 1-4).
            // {jawaban}/{tindak_lanjut} disusun OutageCustomerConversationService.
            WhatsappEventType::OutageCustomerInquiry->value => 'Halo {customer_name}, kami mendeteksi internet Anda terputus sejak pukul {down_at}.'.PHP_EOL.'Boleh kami tahu kondisinya? Balas dengan angka:'.PHP_EOL.'1 = Listrik padam'.PHP_EOL.'2 = Modem sengaja dimatikan sebentar (±1 jam)'.PHP_EOL.'3 = Modem dimatikan lebih lama (sampai hari ini)'.PHP_EOL.'4 = Tidak ada apa-apa / tidak tahu'.PHP_EOL.'— {company_name} | CS {cs_number}',
            WhatsappEventType::OutageCustomerInquiryAck->value => 'Terima kasih {customer_name}, jawaban Anda kami catat: {jawaban}.'.PHP_EOL.'{tindak_lanjut}'.PHP_EOL.'— {company_name} | CS {cs_number}',
            WhatsappEventType::OutageCustomerInquiryFollowup->value => 'Halo {customer_name}, internet Anda masih terpantau terputus. Apakah modem sudah dinyalakan kembali?'.PHP_EOL.'Balas: 1 = sudah, 2 = belum'.PHP_EOL.'— {company_name}',
            WhatsappEventType::OutageCustomerInquiryClosed->value => 'Halo {customer_name}, koneksi internet Anda sudah terpantau normal kembali ✅. Terima kasih atas informasinya.'.PHP_EOL.'— {company_name} | CS {cs_number}',

            // v0.29.3 — bot menu WhatsApp pelanggan + ganti WiFi mandiri.
            // Semua teks di bawah bisa diedit admin di Template WA (grup "Bot
            // Pelanggan"). {salam} = pagi/siang/sore/malam otomatis (jam WIB).
            WhatsappEventType::BotMenuCustomer->value => '{salam} Bapak/Ibu {nama} 👋 Terima kasih sudah menghubungi {perusahaan}. Ada yang bisa kami bantu? Balas dengan angka:'.PHP_EOL.'1. Konfirmasi pembayaran'.PHP_EOL.'2. Ganti nama WiFi'.PHP_EOL.'3. Ganti password WiFi'.PHP_EOL.'4. Lampu modem merah / internet mati'.PHP_EOL.'5. Pertanyaan atau keluhan lain (dibantu CS)'.PHP_EOL.'Ketik MENU kapan saja untuk kembali ke sini.',
            WhatsappEventType::BotMenuNew->value => '{salam} 👋 Terima kasih sudah menghubungi {perusahaan}. Nomor ini belum terdaftar di sistem kami. Balas dengan angka:'.PHP_EOL.'1. Info paket & pemasangan baru'.PHP_EOL.'2. Saya sudah berlangganan (daftarkan nomor ini)'.PHP_EOL.'3. Pertanyaan lain (dibantu CS)',
            WhatsappEventType::BotInvalidChoice->value => 'Maaf, pilihan tidak dikenali. {petunjuk}',
            WhatsappEventType::BotCsHandoff->value => '{salam} Baik Bapak/Ibu {nama}, {catatan} Tim CS kami akan segera membantu Anda — mohon tunggu sebentar ya 🙏 — {perusahaan}',
            WhatsappEventType::BotPaymentBill->value => 'Bapak/Ibu {nama}, berikut tagihan Anda yang belum lunas:'.PHP_EOL.'{daftar_tagihan}'.PHP_EOL.'Silakan kirim FOTO bukti transfer Anda di chat ini, nanti akan kami teruskan ke CS untuk dikonfirmasi 🙏 — {perusahaan}',
            WhatsappEventType::BotPaymentNoBill->value => 'Bapak/Ibu {nama}, saat ini tidak ada tagihan yang belum lunas di sistem kami ✅. Jika ada pertanyaan lain, ketik MENU. Terima kasih — {perusahaan}',
            WhatsappEventType::BotPaymentProofReceived->value => 'Terima kasih Bapak/Ibu {nama}, bukti pembayaran Anda sudah kami terima dan akan dicek oleh CS kami. Mohon tunggu konfirmasi ya 🙏 — {perusahaan}',
            WhatsappEventType::BotWifiNoModem->value => 'Mohon maaf Bapak/Ibu {nama}, perangkat modem Anda belum terhubung ke sistem kami sehingga perubahan WiFi belum bisa dilakukan otomatis. Kami teruskan ke CS untuk dibantu ya 🙏 — {perusahaan}',
            WhatsappEventType::BotWifiChooseModem->value => 'Bapak/Ibu {nama}, Anda memiliki lebih dari satu perangkat. Pilih perangkat yang ingin diubah dengan membalas angka:'.PHP_EOL.'{daftar_modem}',
            WhatsappEventType::BotWifiChooseBand->value => 'Pilih jaringan WiFi yang ingin diubah, Bapak/Ibu {nama}:'.PHP_EOL.'1. 2.4 GHz'.PHP_EOL.'2. 5 GHz'.PHP_EOL.'3. Keduanya',
            WhatsappEventType::BotWifiAskSsid->value => 'Silakan ketik NAMA WiFi (SSID) baru yang Anda inginkan, Bapak/Ibu {nama}.'.PHP_EOL.'(1–32 karakter, tanpa spasi di awal/akhir)',
            WhatsappEventType::BotWifiAskPassword->value => 'Silakan ketik PASSWORD WiFi baru yang Anda inginkan, Bapak/Ibu {nama}.'.PHP_EOL.'(8–63 karakter, tanpa spasi di awal/akhir)',
            WhatsappEventType::BotWifiInvalidValue->value => 'Maaf, nilai yang Anda kirim belum sesuai. {aturan}'.PHP_EOL.'Silakan ketik ulang.',
            WhatsappEventType::BotWifiConfirm->value => '{ringkasan}'.PHP_EOL.'Balas:'.PHP_EOL.'1. Ya, terapkan'.PHP_EOL.'2. Ketik ulang',
            WhatsappEventType::BotWifiProcessing->value => 'Baik Bapak/Ibu {nama}, sedang kami proses. WiFi Anda akan terputus sebentar lalu tersambung kembali dengan pengaturan baru. Mohon tunggu ±1 menit ya 🙏 — {perusahaan}',
            WhatsappEventType::BotWifiSuccess->value => 'Berhasil ✅ Bapak/Ibu {nama}. {hasil}'.PHP_EOL.'Silakan sambungkan ulang perangkat Anda ke WiFi dengan pengaturan baru. Terima kasih — {perusahaan}',
            WhatsappEventType::BotWifiFailed->value => 'Mohon maaf Bapak/Ibu {nama}, perubahan WiFi belum berhasil diterapkan otomatis. Permintaan Anda sudah kami teruskan ke teknisi untuk dikerjakan manual ya 🙏 Terima kasih atas kesabarannya — {perusahaan}',
            WhatsappEventType::BotWifiOffline->value => 'Mohon maaf Bapak/Ibu {nama}, modem Anda sedang offline/bermasalah sehingga perubahan WiFi belum bisa dilakukan sekarang. Jika internet Anda sedang mati, balas MENU lalu pilih 4 untuk pengecekan gangguan. — {perusahaan}',
            WhatsappEventType::BotWifiDailyLimit->value => 'Mohon maaf Bapak/Ibu {nama}, {jenis} hanya bisa dilakukan {batas} kali per hari dan kuota hari ini sudah digunakan. Silakan coba lagi besok, atau ketik MENU untuk bantuan lain 🙏 — {perusahaan}',
            WhatsappEventType::BotOutageDown->value => 'Bapak/Ibu {nama}, kami cek dan memang terdeteksi gangguan pada koneksi Anda. {keterangan}'.PHP_EOL.'Nomor laporan: {kode}'.PHP_EOL.'Tim teknisi kami sedang menanganinya. Terima kasih atas kesabarannya 🙏 — {perusahaan}',
            WhatsappEventType::BotOutageOnline->value => 'Bapak/Ibu {nama}, modem Anda saat ini terpantau ONLINE ✅. {saran}'.PHP_EOL.'Jika masih bermasalah, balas MENU lalu pilih 5 agar dibantu CS. — {perusahaan}',
            WhatsappEventType::BotNewInfoPackage->value => '{salam} 👋 Terima kasih atas minat Anda berlangganan {perusahaan}. Tim CS kami akan segera menghubungi Anda untuk menjelaskan pilihan paket, biaya pemasangan, dan ketersediaan jaringan di lokasi Anda. Mohon tunggu ya 🙏',
            WhatsappEventType::BotNewSubscriberAsk->value => 'Baik, untuk kami daftarkan nomor ini ke akun Anda, silakan kirim dalam satu pesan:'.PHP_EOL.'• Nama pelanggan'.PHP_EOL.'• Alamat pemasangan atau ID pelanggan'.PHP_EOL.'Nanti akan kami teruskan ke admin untuk diverifikasi. Terima kasih — {perusahaan}',
            // v0.29.3 (2.5) — ringkasan ke GRUP teknisi saat ganti WiFi bot GAGAL.
            // PASSWORD TIDAK PERNAH ditulis di sini (hanya "lihat di BOSS" + link).
            WhatsappEventType::BotWifiManualHandoff->value => '🔧 *Permintaan ganti WiFi — perlu dikerjakan MANUAL*'.PHP_EOL.'Jenis: {jenis} ({band})'.PHP_EOL.'Pelanggan: {nama} (CID {cid})'.PHP_EOL.'Modem: SN {sn} · MAC {mac}'.PHP_EOL.'{nilai_baru}'.PHP_EOL.'Alasan gagal otomatis: {alasan}'.PHP_EOL.'Detail & password baru (khusus staf login): {link}'.PHP_EOL.'Mohon dikerjakan manual ya 🙏',
        ];

        Tenant::all()->each(function (Tenant $tenant) use ($defaults) {
            foreach ($defaults as $eventType => $content) {
                WhatsappMessageTemplate::withoutGlobalScopes()->firstOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'reseller_id' => null,
                        'event_type' => $eventType,
                    ],
                    [
                        'content' => $content,
                        'is_active' => true,
                    ]
                );
            }
        });

        // v0.13.5.4 — template invoice_issued tenant lama diperbarui HANYA bila
        // isinya PERSIS bawaan lama (belum diedit admin). Yang sudah diedit
        // dibiarkan utuh dan dilaporkan jumlahnya.
        $newInvoiceIssued = $defaults[WhatsappEventType::InvoiceIssued->value];
        $updated = 0;
        $leftEdited = 0;
        WhatsappMessageTemplate::withoutGlobalScopes()
            ->where('event_type', WhatsappEventType::InvoiceIssued->value)
            ->whereNull('reseller_id')
            ->get()
            ->each(function (WhatsappMessageTemplate $tpl) use ($newInvoiceIssued, &$updated, &$leftEdited) {
                if ($tpl->content === self::LEGACY_INVOICE_ISSUED) {
                    $tpl->update(['content' => $newInvoiceIssued]);
                    $updated++;
                } elseif ($tpl->content !== $newInvoiceIssued) {
                    $leftEdited++;
                }
            });

        $this->command?->info("invoice_issued: {$updated} template diperbarui ke bawaan baru, {$leftEdited} dibiarkan (sudah diedit admin).");

        // v0.13.5.5 (T3) — payment_received: pola sama, HANYA update yang isinya
        // PERSIS bawaan lama (belum diedit admin), supaya {paid_date} + sebutan
        // kuitansi masuk. Yang sudah diedit dibiarkan utuh.
        $newPaymentReceived = $defaults[WhatsappEventType::PaymentReceived->value];
        $prUpdated = 0;
        $prLeftEdited = 0;
        WhatsappMessageTemplate::withoutGlobalScopes()
            ->where('event_type', WhatsappEventType::PaymentReceived->value)
            ->whereNull('reseller_id')
            ->get()
            ->each(function (WhatsappMessageTemplate $tpl) use ($newPaymentReceived, &$prUpdated, &$prLeftEdited) {
                if ($tpl->content === self::LEGACY_PAYMENT_RECEIVED) {
                    $tpl->update(['content' => $newPaymentReceived]);
                    $prUpdated++;
                } elseif ($tpl->content !== $newPaymentReceived) {
                    $prLeftEdited++;
                }
            });

        $this->command?->info("payment_received: {$prUpdated} template diperbarui ke bawaan baru, {$prLeftEdited} dibiarkan (sudah diedit admin).");

        // v0.29.3 (perbaikan uji live) — bot_wifi_failed & bot_wifi_daily_limit:
        // pola legacy-match yang sama. HANYA update yang isinya PERSIS bawaan
        // lama (belum diedit admin); yang sudah diedit dibiarkan.
        $this->updateLegacyBotTemplate(
            WhatsappEventType::BotWifiFailed->value,
            self::LEGACY_BOT_WIFI_FAILED,
            $defaults[WhatsappEventType::BotWifiFailed->value],
        );
        $this->updateLegacyBotTemplate(
            WhatsappEventType::BotWifiDailyLimit->value,
            self::LEGACY_BOT_WIFI_DAILY_LIMIT,
            $defaults[WhatsappEventType::BotWifiDailyLimit->value],
        );

        // v0.10.4 (perbaikan) — outage_customer_notice dulu = pembungkus
        // '{outage_message}' (teks disusun dari outage_settings). Kini teks
        // penuh ada di template. Template tenant yang isinya PERSIS pembungkus
        // lama (belum diedit admin) diperbarui ke teks started baru; selain itu
        // dibiarkan. (Dua event baru _updated/_resolved sudah dibuat firstOrCreate.)
        $newStarted = $defaults[WhatsappEventType::OutageCustomerNotice->value];
        $ocUpdated = 0;
        $ocLeft = 0;
        WhatsappMessageTemplate::withoutGlobalScopes()
            ->where('event_type', WhatsappEventType::OutageCustomerNotice->value)
            ->whereNull('reseller_id')
            ->get()
            ->each(function (WhatsappMessageTemplate $tpl) use ($newStarted, &$ocUpdated, &$ocLeft) {
                if ($tpl->content === self::LEGACY_OUTAGE_NOTICE) {
                    $tpl->update(['content' => $newStarted]);
                    $ocUpdated++;
                } elseif ($tpl->content !== $newStarted) {
                    $ocLeft++;
                }
            });

        $this->command?->info("outage_customer_notice: {$ocUpdated} template diperbarui dari pembungkus lama, {$ocLeft} dibiarkan (sudah diedit admin).");
    }

    /**
     * Update template tenant (reseller_id null) HANYA bila isinya PERSIS teks
     * bawaan lama (belum diedit admin). Pola sama dengan invoice_issued dkk.
     */
    private function updateLegacyBotTemplate(string $eventType, string $legacy, string $new): void
    {
        $updated = 0;
        $leftEdited = 0;
        WhatsappMessageTemplate::withoutGlobalScopes()
            ->where('event_type', $eventType)
            ->whereNull('reseller_id')
            ->get()
            ->each(function (WhatsappMessageTemplate $tpl) use ($legacy, $new, &$updated, &$leftEdited) {
                if ($tpl->content === $legacy) {
                    $tpl->update(['content' => $new]);
                    $updated++;
                } elseif ($tpl->content !== $new) {
                    $leftEdited++;
                }
            });

        $this->command?->info("{$eventType}: {$updated} template diperbarui ke bawaan baru, {$leftEdited} dibiarkan (sudah diedit admin).");
    }
}
