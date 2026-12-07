<?php

namespace Tests\Feature\Whatsapp;

use Tests\TestCase;

/**
 * v0.10.4 — jaminan ARSITEKTUR (pola WhatsappManualBypassArchitectureTest):
 * OutageSendContext (bypass gerbang → kirim ke nomor uji) HANYA boleh dibangun
 * oleh OutageCustomerNotifier. Tidak ada jalur lain yang membuat context ini
 * atau memakai recipientOverride selain notifier → tidak mungkin ada kiriman
 * insiden TEST yang lolos ke nomor selain nomor uji. Scan source, bukan reflection.
 */
class OutageSendContextArchitectureTest extends TestCase
{
    private function appPhpFiles(): array
    {
        $dir = base_path('app');
        $files = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    public function test_outage_send_context_is_constructed_only_in_the_notifier(): void
    {
        $constructors = [];
        foreach ($this->appPhpFiles() as $path) {
            $src = (string) file_get_contents($path);
            if (str_contains($src, 'new OutageSendContext(')) {
                $constructors[] = str_replace(base_path().'/', '', $path);
            }
        }

        sort($constructors);

        $this->assertSame(
            [
                'app/Services/Network/Outage/OutageCustomerInquiryService.php',
                'app/Services/Network/Outage/OutageCustomerNotifier.php',
            ],
            $constructors,
            'OutageSendContext hanya boleh dibangun oleh OutageCustomerNotifier (notif satu arah) + OutageCustomerInquiryService (pertanyaan dua arah, v0.10.5).'
        );
    }

    public function test_recipient_override_on_outage_context_only_in_notifier(): void
    {
        // Pemakaian OutageSendContext (sebagai tipe/param) selain di notifier +
        // gateway (yang membacanya) tidak boleh ada.
        $allowed = [
            'app/Services/Network/Outage/OutageCustomerNotifier.php',
            'app/Services/Network/Outage/OutageCustomerInquiryService.php',
            'app/Services/Whatsapp/WhatsappGatewayService.php',
            'app/Support/Whatsapp/OutageSendContext.php',
        ];

        $referencing = [];
        foreach ($this->appPhpFiles() as $path) {
            $src = (string) file_get_contents($path);
            if (str_contains($src, 'OutageSendContext')) {
                $referencing[] = str_replace(base_path().'/', '', $path);
            }
        }

        sort($referencing);
        sort($allowed);

        $this->assertSame($allowed, $referencing, 'OutageSendContext hanya boleh disebut oleh notifier, gateway (pembaca), dan definisinya.');
    }
}
