<div class="p-4 sm:p-6 max-w-2xl mx-auto">
    <h1 class="text-xl font-semibold mb-4">Pengaturan Outage Engine</h1>

    @if (session('outage-settings-saved'))
        <div class="mb-3 rounded-md bg-green-50 text-green-800 px-3 py-2 text-sm">{{ session('outage-settings-saved') }}</div>
    @endif

    <form wire:submit="save" class="space-y-4 rounded-lg border border-gray-200 bg-white p-4">
        <label class="flex items-center gap-2">
            <input type="checkbox" wire:model="outage_enabled" class="rounded border-gray-300">
            <span class="text-sm font-medium">Aktifkan deteksi gangguan</span>
        </label>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="block text-sm font-medium mb-1">Masa tenggang (menit)</label>
                <input type="number" wire:model="grace_minutes" class="w-full border-gray-300 rounded-md text-sm">
                @error('grace_minutes')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Min. pelanggan untuk insiden massal/VLAN</label>
                <input type="number" wire:model="mass_min_customers" class="w-full border-gray-300 rounded-md text-sm">
                @error('mass_min_customers')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Jendela massal (menit)</label>
                <input type="number" wire:model="mass_window_minutes" class="w-full border-gray-300 rounded-md text-sm">
                @error('mass_window_minutes')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Min. pelanggan untuk insiden ODP</label>
                <input type="number" wire:model="odp_min_customers" class="w-full border-gray-300 rounded-md text-sm">
                @error('odp_min_customers')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Rasio ODP (%)</label>
                <input type="number" wire:model="odp_ratio" class="w-full border-gray-300 rounded-md text-sm">
                @error('odp_ratio')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Retensi transisi (hari)</label>
                <input type="number" wire:model="retention_transition_days" class="w-full border-gray-300 rounded-md text-sm">
                @error('retention_transition_days')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Retensi insiden selesai (hari)</label>
                <input type="number" wire:model="retention_incident_days" class="w-full border-gray-300 rounded-md text-sm">
                @error('retention_incident_days')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
            </div>
        </div>

        <div class="border-t border-gray-200 pt-4">
            <h2 class="text-sm font-semibold mb-1">Sweep VLAN 9 & Self-check PPPoE</h2>
            <p class="text-xs text-gray-500 mb-3">Sweep VLAN 9 berkala adalah penentu Down untuk semua pelanggan ber-CRU. Self-check memverifikasi modem lalu memperbaiki PPPoE yang terverifikasi putus.</p>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="block text-sm font-medium mb-1">Interval sweep VLAN 9 (menit)</label>
                    <input type="number" wire:model="vlan9_sweep_minutes" class="w-full border-gray-300 rounded-md text-sm">
                    @error('vlan9_sweep_minutes')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Timeout connection request (detik)</label>
                    <input type="number" wire:model="cr_timeout_seconds" class="w-full border-gray-300 rounded-md text-sm">
                    @error('cr_timeout_seconds')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Mode self-check</label>
                    <select wire:model="selfcheck_mode" class="w-full border-gray-300 rounded-md text-sm">
                        <option value="off">Mati — tidak memverifikasi/memperbaiki</option>
                        <option value="simulasi">Simulasi — verifikasi + catat "akan …" (nol tulis ke modem)</option>
                        <option value="otomatis">Otomatis — perbaiki sungguhan (semua guard)</option>
                    </select>
                    @error('selfcheck_mode')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                    <p class="text-xs text-amber-700 mt-1">Mulai dari Simulasi. Nyalakan Otomatis hanya setelah meninjau daftar simulasi.</p>
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Maks self-check otomatis / jam</label>
                    <input type="number" wire:model="selfcheck_max_per_hour" class="w-full border-gray-300 rounded-md text-sm">
                    @error('selfcheck_max_per_hour')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Cooldown per perangkat (jam)</label>
                    <input type="number" wire:model="selfcheck_cooldown_hours" class="w-full border-gray-300 rounded-md text-sm">
                    @error('selfcheck_cooldown_hours')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Verifikasi ulang setelah (menit)</label>
                    <input type="number" wire:model="selfcheck_verify_after_minutes" class="w-full border-gray-300 rounded-md text-sm">
                    @error('selfcheck_verify_after_minutes')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </div>
            </div>
        </div>

        <div class="rounded-md border border-gray-200 p-3">
            <h2 class="text-sm font-semibold mb-2">Alert Grup Teknisi (Gangguan Massal 2 Arah)</h2>
            <label class="flex items-center gap-2 mb-3">
                <input type="checkbox" wire:model="group_alert_enabled" class="rounded border-gray-300">
                <span class="text-sm font-medium">Aktifkan alert gangguan ke grup teknisi</span>
            </label>

            <div class="mb-3">
                <label class="block text-sm font-medium mb-1">Grup tujuan alert gangguan</label>
                <select wire:model="outage_group_id" class="w-full border-gray-300 rounded-md text-sm">
                    <option value="">— Tidak ada (alert tidak dikirim) —</option>
                    @foreach ($this->availableGroups() as $g)
                        <option value="{{ $g->id }}">{{ $g->label }} (…{{ substr($g->jid, -8) }} · {{ $g->session_key }})</option>
                    @endforeach
                </select>
                @error('outage_group_id')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                <p class="text-xs text-amber-700 mt-1">Alert gangguan TIDAK pernah dikirim ke grup default/Support — wajib pilih grup eksplisit di sini. Kosong = tidak kirim. Grup ini juga jadi satu-satunya grup yang pesan masuknya diproses (allowlist disinkronkan ke gateway saat disimpan).</p>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="block text-sm font-medium mb-1">Timeout jawaban (menit)</label>
                    <input type="number" wire:model="group_answer_timeout_minutes" class="w-full border-gray-300 rounded-md text-sm">
                    @error('group_answer_timeout_minutes')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                    <p class="text-xs text-gray-500 mt-1">Tanpa jawaban selama ini = dianggap TIDAK ada pekerjaan.</p>
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Pengingat sebelum ETA (menit)</label>
                    <input type="number" wire:model="group_pre_eta_reminder_minutes" class="w-full border-gray-300 rounded-md text-sm">
                    @error('group_pre_eta_reminder_minutes')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Maks pesan grup / insiden</label>
                    <input type="number" wire:model="group_max_messages_per_incident" class="w-full border-gray-300 rounded-md text-sm">
                    @error('group_max_messages_per_incident')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Maks pesan grup / jam (tenant)</label>
                    <input type="number" wire:model="group_max_messages_per_hour" class="w-full border-gray-300 rounded-md text-sm">
                    @error('group_max_messages_per_hour')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </div>
            </div>
            <p class="text-xs text-gray-500 mt-2">Menyalakan saklar men-set baseline ke waktu simpan — hanya insiden yang dibuka setelahnya yang di-alert (insiden lama tidak).</p>
        </div>

        {{-- v0.10.4 — Notif gangguan ke pelanggan (satu arah) --}}
        <div class="border rounded-lg p-4 space-y-4">
            <h2 class="font-semibold">Notifikasi Gangguan ke Pelanggan</h2>
            <p class="text-xs text-gray-500">Notif SATU ARAH untuk insiden MASSAL yang dijawab teknisi "Ya": perbaikan + ETA, update saat ETA diperpanjang, dan selesai saat pulih. Dikirim jam berapa pun (kelas urgent — melewati jendela jam &amp; plafon harian gabungan).</p>

            <div>
                <label class="block text-sm font-medium mb-1">Mode notif pelanggan</label>
                <select wire:model="customer_notify_mode" class="w-full border-gray-300 rounded-md text-sm">
                    <option value="off">Mati (tidak ada notif pelanggan)</option>
                    <option value="uji">Uji (insiden nyata disimulasikan; insiden TEST dikirim ke nomor uji)</option>
                    <option value="aktif">Aktif (kirim ke pelanggan sungguhan)</option>
                </select>
                @error('customer_notify_mode')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                <p class="text-xs text-amber-700 mt-1">"Aktif" TETAP butuh <b>Notifikasi Otomatis ON</b> dan <b>Mode Uji OFF</b> di Konfig WA Gateway — selama keduanya belum disetel, notif ke pelanggan nyata akan diblok gerbang (tercatat sebagai dilewati). Insiden TEST selalu dikirim ke nomor uji saja.</p>
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="block text-sm font-medium mb-1">Maks notif / insiden</label>
                    <input type="number" wire:model="customer_notify_max_per_incident" class="w-full border-gray-300 rounded-md text-sm">
                    @error('customer_notify_max_per_incident')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Maks notif / jam (tenant)</label>
                    <input type="number" wire:model="customer_notify_max_per_hour" class="w-full border-gray-300 rounded-md text-sm">
                    @error('customer_notify_max_per_hour')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Maks kirim uji / tahap (insiden TEST)</label>
                    <input type="number" wire:model="test_max_per_incident" class="w-full border-gray-300 rounded-md text-sm">
                    @error('test_max_per_incident')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </div>
            </div>

            <div class="rounded-md bg-gray-50 border border-gray-200 p-3 text-sm">
                <p class="text-gray-700">Teks pesan 3 tahap (Perbaikan dimulai / Estimasi diperbarui / Perbaikan selesai) kini diatur di
                    <a href="{{ route('web.whatsapp-gateway.index') }}" class="text-primary hover:underline font-medium">Template WA Gateway</a>
                    (grup "Gangguan"), seperti template pelanggan lain.</p>
                <p class="text-xs text-gray-500 mt-1">Placeholder tersedia: <code>{customer_name}</code> <code>{region}</code> <code>{eta}</code> <code>{company_name}</code> <code>{cs_number}</code>.</p>
            </div>
        </div>

        {{-- v0.10.5 — Pertanyaan dua arah + tiket --}}
        <div class="rounded-lg border border-gray-200 bg-white p-4 space-y-3">
            <h2 class="font-semibold">Pertanyaan Dua Arah ke Pelanggan + Tiket</h2>
            <p class="text-xs text-gray-500">Teks pertanyaan (balas 1–4), konfirmasi, tanya ulang, dan pesan pulih diatur di
                <a href="{{ route('web.whatsapp-gateway.index') }}" class="text-primary hover:underline font-medium">Template WA Gateway</a> (grup "Gangguan"). Mode & batas mengikuti "Notifikasi Gangguan ke Pelanggan" di atas (uji → insiden nyata hanya disimulasikan; insiden TEST ke nomor uji).</p>
            <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
                <div>
                    <label class="block text-sm font-medium mb-1">Debounce individual (menit)</label>
                    <input type="number" wire:model="inquiry_debounce_minutes" class="w-full border-gray-300 rounded-md text-sm">
                    @error('inquiry_debounce_minutes')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Timeout tanpa jawaban → tiket (menit)</label>
                    <input type="number" wire:model="inquiry_reply_timeout_minutes" class="w-full border-gray-300 rounded-md text-sm">
                    @error('inquiry_reply_timeout_minutes')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Ukuran sampel insiden massal</label>
                    <input type="number" wire:model="mass_inquiry_sample_size" class="w-full border-gray-300 rounded-md text-sm">
                    @error('mass_inquiry_sample_size')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Ambang "listrik padam" → power_outage</label>
                    <input type="number" wire:model="mass_power_threshold" class="w-full border-gray-300 rounded-md text-sm">
                    @error('mass_power_threshold')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Perpanjang follow-up "belum" (menit)</label>
                    <input type="number" wire:model="followup_extend_minutes" class="w-full border-gray-300 rounded-md text-sm">
                    @error('followup_extend_minutes')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">ETA "dimatikan lama" sampai jam (HH:MM)</label>
                    <input type="text" wire:model="intentional_long_until" placeholder="21:00" class="w-full border-gray-300 rounded-md text-sm">
                    @error('intentional_long_until')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Maks kirim ulang bantuan</label>
                    <input type="number" wire:model="inquiry_max_help_resend" class="w-full border-gray-300 rounded-md text-sm">
                    @error('inquiry_max_help_resend')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Cooldown tanya ulang (jam)</label>
                    <input type="number" wire:model="inquiry_cooldown_hours" class="w-full border-gray-300 rounded-md text-sm">
                    @error('inquiry_cooldown_hours')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Maks pertanyaan / insiden TEST</label>
                    <input type="number" wire:model="test_max_inquiry_per_incident" class="w-full border-gray-300 rounded-md text-sm">
                    @error('test_max_inquiry_per_incident')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </div>
            </div>
        </div>

        <button type="submit" class="px-4 py-2 bg-primary text-white rounded-md text-sm">Simpan</button>
    </form>
</div>
