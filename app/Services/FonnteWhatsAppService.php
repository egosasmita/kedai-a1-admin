<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FonnteWhatsAppService
{
    public function sendText(string $target, string $message, int $payrollId): ?string
    {
        $token = config('services.fonnte.token');

        if (! is_string($token) || trim($token) === '') {
            Log::warning('Fonnte token is not configured for payroll notification.', [
                'payroll_id' => $payrollId,
            ]);

            return 'token Fonnte belum diatur pada FONNTE_TOKEN.';
        }

        try {
            $response = Http::asMultipart()
                ->withHeaders(['Authorization' => $token])
                ->connectTimeout(5)
                ->timeout(15)
                ->post('https://api.fonnte.com/send', [
                    'target' => $target,
                    'message' => $message,
                    'countryCode' => '62',
                ]);
        } catch (ConnectionException) {
            Log::error('Fonnte connection failed for payroll notification.', [
                'payroll_id' => $payrollId,
            ]);

            return 'layanan Fonnte tidak dapat dihubungi.';
        }

        $result = $response->json();
        if (! $response->successful() || ! is_array($result) || ($result['status'] ?? false) !== true) {
            Log::warning('Fonnte rejected a payroll notification.', [
                'payroll_id' => $payrollId,
                'http_status' => $response->status(),
            ]);

            return 'Fonnte menolak pesan atau terjadi kesalahan.';
        }

        return null;
    }
}
