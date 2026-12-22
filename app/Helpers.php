<?php
declare(strict_types=1);

class Helpers
{
    public static function jsonResponse(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function errorResponse(string $message, int $status = 400, array $extra = []): never
    {
        self::jsonResponse(array_merge(['error' => $message, 'success' => false], $extra), $status);
    }

    public static function getJsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    public static function castBooleans(array $row, array $boolFields): array
    {
        foreach ($boolFields as $f) {
            if (array_key_exists($f, $row)) {
                $row[$f] = (bool)$row[$f];
            }
        }
        return $row;
    }

    public static function castNumbers(array $row, array $numFields): array
    {
        foreach ($numFields as $f) {
            if (array_key_exists($f, $row) && $row[$f] !== null) {
                $row[$f] = (float)$row[$f];
            }
        }
        return $row;
    }

    public static function decodeJsonFields(array $row, array $jsonFields): array
    {
        foreach ($jsonFields as $f) {
            if (array_key_exists($f, $row) && is_string($row[$f])) {
                $decoded = json_decode($row[$f], true);
                $row[$f] = $decoded !== null ? $decoded : [];
            } elseif (array_key_exists($f, $row) && $row[$f] === null) {
                $row[$f] = [];
            }
        }
        return $row;
    }

    public static function formatDates(array $row, array $dateFields = ['createdAt', 'updatedAt']): array
    {
        foreach ($dateFields as $f) {
            if (array_key_exists($f, $row) && is_string($row[$f]) && $row[$f] !== '') {
                $row[$f] = Database::toIso($row[$f]);
            }
        }
        return $row;
    }

    public static function amountToWordsIndian(float $amount): string
    {
        $rupees = (int)floor(abs($amount));
        $paise = (int)round((abs($amount) - $rupees) * 100);
        if ($rupees === 0 && $paise === 0) return 'Zero Rupees Only';

        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
            'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

        $twoDigits = function (int $n) use ($ones, $tens): string {
            if ($n < 20) return $ones[$n];
            return trim($tens[(int)floor($n / 10)] . ' ' . $ones[$n % 10]);
        };

        $parts = [];
        $crore = (int)floor($rupees / 10000000);
        $rupees %= 10000000;
        $lakh = (int)floor($rupees / 100000);
        $rupees %= 100000;
        $thousand = (int)floor($rupees / 1000);
        $rupees %= 1000;
        $hundred = (int)floor($rupees / 100);
        $rem = $rupees % 100;

        if ($crore > 0) $parts[] = $twoDigits($crore) . ' Crore';
        if ($lakh > 0) $parts[] = $twoDigits($lakh) . ' Lakh';
        if ($thousand > 0) $parts[] = $twoDigits($thousand) . ' Thousand';
        if ($hundred > 0) $parts[] = $ones[$hundred] . ' Hundred';
        if ($rem > 0) $parts[] = $twoDigits($rem);

        $str = trim(implode(' ', $parts)) . ' Rupees';
        if ($paise > 0) {
            $str .= ' and ' . $twoDigits($paise) . ' Paise';
        }
        return $str . ' Only';
    }

    public static function getShareSecret(): string
    {
        return getenv('SHARE_TOKEN_SECRET') ?: 'pakkachittha-share-secret-2026';
    }

    public static function makeShareSig(string $type, string $entityId, string $businessId): string
    {
        return substr(hash_hmac('sha256', "{$type}:{$entityId}:{$businessId}", self::getShareSecret()), 0, 16);
    }

    public static function verifyShareSig(string $sig, string $type, string $entityId, string $businessId): bool
    {
        $expected = self::makeShareSig($type, $entityId, $businessId);
        return hash_equals($expected, $sig);
    }

    public static function logAudit(array $session, string $action, string $entityType, ?string $entityId = null, array $meta = []): void
    {
        try {
            $bizId = $session['activeBusiness']['id'] ?? null;
            $actorId = $session['user']['id'] ?? null;
            if (!$bizId || !$actorId) {
                return;
            }
            Database::insert('AuditEvent', [
                'id' => Database::cuid(),
                'businessId' => $bizId,
                'actorUserId' => $actorId,
                'action' => $action,
                'entityType' => $entityType,
                'entityId' => $entityId,
                'metadata' => !empty($meta) ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
                'ipAddress' => $_SERVER['REMOTE_ADDR'] ?? null,
                'createdAt' => Database::now(),
            ]);
        } catch (Throwable) {
            // Audit logging must never break primary business transactions
        }
    }

    public static function resolveBusinessCategory(?string $tradeType, ?string $explicitCategory = null): string
    {
        $cat = strtoupper(trim((string)$explicitCategory));
        if (in_array($cat, ['RESTAURANT', 'TRANSPORT', 'COACHING', 'CONSTRUCTION'], true)) {
            return $cat;
        }
        $t = strtolower(trim((string)$tradeType));
        if ($t === '') {
            return $cat === 'GENERAL' ? 'GENERAL' : 'GENERAL';
        }
        $restSubs = ['restaurant', 'cafe', 'fast food outlet', 'cloud kitchen', 'bakery', 'food court', 'sweet shop', 'hotel restaurant', 'food & beverage', 'f&b'];
        if (in_array($t, $restSubs, true)) return 'RESTAURANT';

        $transportSubs = ['transport company', 'fleet operator', 'truck owner', 'logistics company', 'goods carrier', 'vehicle rental & transportation', 'transport', 'transport & logistics'];
        if (in_array($t, $transportSubs, true)) return 'TRANSPORT';

        $coachingSubs = ['coaching classes', 'competitive exam institute', 'computer training institute', 'skill development institute', 'tuition classes', 'professional training centre', 'coaching', 'education'];
        if (in_array($t, $coachingSubs, true)) return 'COACHING';

        $constructionSubs = ['construction contractor', 'civil contractor', 'building construction', 'infrastructure contractor', 'interior contractor', 'material supply contractor', 'construction', 'contractor'];
        if (in_array($t, $constructionSubs, true)) return 'CONSTRUCTION';

        return 'GENERAL';
    }
}
