<?php

namespace App\Enums;

/**
 * v0.29.3 — state percakapan bot WhatsApp pelanggan. Disimpan di
 * `whatsapp_bot_sessions.state`. Data alur (modem terpilih, band, nilai SSID/
 * password menunggu konfirmasi) di `context`, bukan di nama state.
 */
enum WhatsappBotState: string
{
    /** Menu utama pelanggan sudah ditampilkan, menunggu balasan angka 1–5. */
    case MenuCustomer = 'menu_customer';

    /** Menu nomor baru sudah ditampilkan, menunggu balasan angka 1–3. */
    case MenuNew = 'menu_new';

    /** Menu 1 (konfirmasi pembayaran) — menunggu FOTO bukti transfer. */
    case PaymentAwaitProof = 'payment_await_proof';

    /** Pelanggan punya >1 modem — menunggu pilih modem (angka). */
    case WifiChooseModem = 'wifi_choose_modem';

    /** Modem dual-band — menunggu pilih 1 (2.4GHz) / 2 (5GHz) / 3 (keduanya). */
    case WifiChooseBand = 'wifi_choose_band';

    /** Menunggu nilai SSID baru diketik. */
    case WifiAwaitSsid = 'wifi_await_ssid';

    /** Menunggu nilai password baru diketik. */
    case WifiAwaitPassword = 'wifi_await_password';

    /** Nilai valid — menunggu konfirmasi 1 (terapkan) / 2 (ketik ulang). */
    case WifiConfirm = 'wifi_confirm';

    /** Nomor baru opsi 2 ("sudah berlangganan") — menunggu nama + alamat/ID. */
    case NewAwaitSubscriber = 'new_await_subscriber';
}
