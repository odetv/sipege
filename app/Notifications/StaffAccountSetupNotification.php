<?php

namespace App\Notifications;

use App\Services\MailConfigService;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StaffAccountSetupNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $setupUrl,
        public string $unitNama,
        public string $jabatanLabel,
        public int $expiryHours = 72,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        // Sinkronkan konfigurasi email dari Pengaturan Layanan
        MailConfigService::applyConfig();

        $nama = $notifiable->nama_lengkap ?? ($notifiable->nama ?? 'Rekan SPPG');

        $subject = "Aktivasi Akun SIPEGE - {$this->unitNama} ({$this->jabatanLabel})";
        $heading = 'Buat Kata Sandi Akun SIPEGE';
        $subheading = $this->unitNama . ' - Badan Gizi Nasional';
        $greeting = "Halo {$nama},";
        $body = "Anda telah didaftarkan sebagai pengguna SIPEGE untuk {$this->unitNama}.\n\n"
            . "Detail akun Anda:\n"
            . "- Email Login: {$notifiable->email}\n"
            . "- Role Akun: Member\n"
            . "- Jabatan: {$this->jabatanLabel}\n\n"
            . 'Silakan klik tombol di bawah ini untuk membuat kata sandi Anda sendiri dan langsung masuk ke sistem SIPEGE:';
        $buttonText = 'Buat Kata Sandi';
        $footerNote = "Tautan aktivasi ini berlaku selama {$this->expiryHours} jam dan hanya dapat digunakan satu kali. Jika Anda tidak mengenali pendaftaran ini, abaikan email ini dengan aman.";

        return (new MailMessage)
            ->subject($subject)
            ->view('emails.auth_notification', [
                'heading' => $heading,
                'subheading' => $subheading,
                'greeting' => $greeting,
                'body' => $body,
                'actionUrl' => $this->setupUrl,
                'buttonText' => $buttonText,
                'footerNote' => $footerNote,
            ]);
    }
}
