<?php

namespace App\Services;

use App\Models\Event;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Facades\Storage;

class EventQrCodeService
{
    public function buildPayload(string $code): string
    {
        return route('shop.index', ['event' => $code]);
    }

    public function generateAndSaveSvg(Event $event): string
    {
        $payload = $event->qr_payload ?: $this->buildPayload($event->code);
        $svg = $this->renderSvg($payload);
        $relativePath = 'events/qr/' . $event->code . '.svg';

        Storage::disk('public')->put($relativePath, $svg);

        return $relativePath;
    }

    public function renderSvg(string $payload): string
    {
        $options = new QROptions([
            'outputType' => QROutputInterface::MARKUP_SVG,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
            'scale' => 8,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
        ]);

        return (new QRCode($options))->render($payload);
    }

    public function renderPng(string $payload): string
    {
        $options = new QROptions([
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
            'scale' => 10,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
        ]);

        return (new QRCode($options))->render($payload);
    }

    public function deleteQrCode(?string $path): void
    {
        if ($path && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }
}
