<?php

namespace App\Services\WhatsApp;

/**
 * Pesan WhatsApp keluar yang diserahkan NotificationService ke WhatsAppGateway.
 *
 *  - to        nomor tujuan format 62... (tanpa "+")
 *  - template  kunci templat ("selesai", "pengingat", "nota"); gateway Cloud API (R3) memetakannya ke templat resmi
 *  - vars      isian templat (plat, tautan, ...), untuk gateway yang butuh parameter terstruktur
 *  - text      teks yang sudah dirender; dipakai ManualWhatsApp sebagai isi draf wa.me
 */
final readonly class WhatsAppMessage
{
    /**
     * @param  array<string, string>  $vars
     */
    public function __construct(
        public string $to,
        public string $template,
        public array $vars,
        public string $text,
    ) {}
}
