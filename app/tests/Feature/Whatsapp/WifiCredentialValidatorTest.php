<?php

namespace Tests\Feature\Whatsapp;

use App\Support\Whatsapp\WifiCredentialValidator;
use Tests\TestCase;

class WifiCredentialValidatorTest extends TestCase
{
    public function test_ssid_valid(): void
    {
        $this->assertNull(WifiCredentialValidator::ssidError('RumahVia'));
        $this->assertNull(WifiCredentialValidator::ssidError('A')); // 1 byte
        $this->assertNull(WifiCredentialValidator::ssidError(str_repeat('x', 32))); // 32 byte
    }

    public function test_ssid_invalid(): void
    {
        $this->assertNotNull(WifiCredentialValidator::ssidError('')); // kosong
        $this->assertNotNull(WifiCredentialValidator::ssidError(str_repeat('x', 33))); // >32
        $this->assertNotNull(WifiCredentialValidator::ssidError(' depan')); // spasi awal
        $this->assertNotNull(WifiCredentialValidator::ssidError('belakang ')); // spasi akhir
        $this->assertNotNull(WifiCredentialValidator::ssidError('WiFi😀')); // emoji multibyte
        $this->assertNotNull(WifiCredentialValidator::ssidError("tab\tini")); // kontrol
    }

    public function test_ssid_multibyte_byte_length(): void
    {
        // "é" = 2 byte di UTF-8; 16× = 32 byte TAPI juga non-ASCII → ditolak.
        $this->assertNotNull(WifiCredentialValidator::ssidError(str_repeat('é', 16)));
    }

    public function test_password_valid(): void
    {
        $this->assertNull(WifiCredentialValidator::passwordError('rahasia8'));
        $this->assertNull(WifiCredentialValidator::passwordError(str_repeat('a', 63)));
    }

    public function test_password_invalid(): void
    {
        $this->assertNotNull(WifiCredentialValidator::passwordError('pendek')); // <8
        $this->assertNotNull(WifiCredentialValidator::passwordError(str_repeat('a', 64))); // >63
        $this->assertNotNull(WifiCredentialValidator::passwordError(' spasiawal1'));
        $this->assertNotNull(WifiCredentialValidator::passwordError('spasiakhir1 '));
        $this->assertNotNull(WifiCredentialValidator::passwordError('emoji😀pass'));
    }
}
