<?php
declare(strict_types=1);

namespace PicPakFeeder\Device;

use PicPakFeeder\Http\Request;

/** Optionale Telemetrie-Header des Rahmens; ungültige Werte werden ignoriert (contracts/device-api.md). */
final class Telemetry
{
    public function __construct(public readonly ?int $batteryMv, public readonly ?string $firmwareVersion)
    {
    }

    public static function fromRequest(Request $request): self
    {
        $battery = null;
        $raw = $request->header('X-Battery-mV');
        if ($raw !== null && preg_match('/^\d{1,5}$/', trim($raw)) === 1 && (int) $raw <= 10000) {
            $battery = (int) $raw;
        }

        $fw = $request->header('X-Firmware-Version');
        if ($fw === null || preg_match('/^[A-Za-z0-9._+-]{1,32}$/', $fw) !== 1) {
            $fw = null;
        }

        return new self($battery, $fw);
    }
}
