<?php

namespace App\Services;

use InvalidArgumentException;

class QrisService
{
    /**
     * Parse an EMVCo QRIS payload into an ordered map of [tag => value].
     *
     * @return array<string, string>
     */
    public function parseTlv(string $payload): array
    {
        $payload = trim($payload);
        if ($payload === '') {
            throw new InvalidArgumentException('Payload QRIS tidak boleh kosong.');
        }

        $tags = [];
        $length = strlen($payload);
        $offset = 0;

        while ($offset < $length) {
            if ($offset + 4 > $length) {
                throw new InvalidArgumentException('Format TLV QRIS terpotong atau tidak lengkap.');
            }

            $tag = substr($payload, $offset, 2);
            $lenStr = substr($payload, $offset + 2, 2);

            if (! ctype_digit($lenStr)) {
                throw new InvalidArgumentException("Panjang tag QRIS [{$tag}] tidak valid.");
            }

            $valueLen = (int) $lenStr;
            $valueStart = $offset + 4;

            if ($valueStart + $valueLen > $length) {
                throw new InvalidArgumentException("Nilai tag QRIS [{$tag}] melebihi panjang payload.");
            }

            $tags[$tag] = substr($payload, $valueStart, $valueLen);
            $offset = $valueStart + $valueLen;
        }

        return $tags;
    }

    /**
     * Calculate CRC-16/CCITT-FALSE (poly 0x1021, init 0xFFFF) as 4-char uppercase hex.
     */
    public function calculateCrc16(string $data): string
    {
        $crc = 0xFFFF;
        $len = strlen($data);

        for ($i = 0; $i < $len; $i++) {
            $crc ^= ord($data[$i]) << 8;
            for ($bit = 0; $bit < 8; $bit++) {
                if (($crc & 0x8000) !== 0) {
                    $crc = (($crc << 1) ^ 0x1021) & 0xFFFF;
                } else {
                    $crc = ($crc << 1) & 0xFFFF;
                }
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }

    /**
     * Validate a static QRIS payload and extract merchant metadata (Tag 59 & Tag 60).
     *
     * @return array{payload: string, merchant_name: string, merchant_city: string, tags: array<string, string>}
     */
    public function validateAndParseQris(string $rawPayload): array
    {
        $payload = trim($rawPayload);
        if (strlen($payload) < 12) {
            throw new InvalidArgumentException('Payload QRIS terlalu pendek.');
        }

        $tag63Prefix = substr($payload, -8, 4);
        $givenCrc = strtoupper(substr($payload, -4));
        if ($tag63Prefix !== '6304' || ! ctype_xdigit($givenCrc)) {
            throw new InvalidArgumentException('Payload QRIS harus diakhiri checksum Tag 6304.');
        }

        $expectedCrc = $this->calculateCrc16(substr($payload, 0, -4));
        if (! hash_equals($expectedCrc, $givenCrc)) {
            throw new InvalidArgumentException('Checksum CRC-16 QRIS tidak valid.');
        }

        $tags = $this->parseTlv($payload);

        if (($tags['00'] ?? null) !== '01') {
            throw new InvalidArgumentException('Format QRIS tidak valid (Tag 00 harus 01).');
        }

        if (($tags['58'] ?? null) !== 'ID') {
            throw new InvalidArgumentException('QRIS harus berkode negara ID (Tag 58).');
        }

        $merchantName = trim((string) ($tags['59'] ?? ''));
        $merchantCity = trim((string) ($tags['60'] ?? ''));

        if ($merchantName === '') {
            throw new InvalidArgumentException('Nama merchant QRIS (Tag 59) tidak ditemukan.');
        }

        return [
            'payload' => $payload,
            'merchant_name' => $merchantName,
            'merchant_city' => $merchantCity,
            'tags' => $tags,
        ];
    }

    /**
     * Convert a valid static QRIS payload into a dynamic QRIS with locked integer amount.
     */
    public function generateDynamicQris(string $staticPayload, int|string $amount): string
    {
        if (is_string($amount)) {
            $trimmed = trim($amount);
            if ($trimmed === '' || ! ctype_digit($trimmed)) {
                throw new InvalidArgumentException('Nominal QRIS harus berupa bilangan bulat positif tanpa titik atau koma.');
            }
            $intAmount = (int) $trimmed;
        } else {
            $intAmount = $amount;
        }

        if ($intAmount <= 0) {
            throw new InvalidArgumentException('Nominal QRIS harus lebih besar dari 0.');
        }

        $parsed = $this->validateAndParseQris($staticPayload);
        $tags = $parsed['tags'];

        // Strip CRC, previous amount, and tip/convenience fee tags (55, 56, 57).
        unset($tags['63'], $tags['54'], $tags['55'], $tags['56'], $tags['57']);

        // Set Point of Initiation Method to Dynamic ('12').
        $tags['01'] = '12';

        $amountStr = (string) $intAmount;
        $rebuilt = '';
        $insertedAmount = false;

        foreach ($tags as $tag => $value) {
            $tagKey = str_pad((string) $tag, 2, '0', STR_PAD_LEFT);

            if (! $insertedAmount && $tagKey === '58') {
                $rebuilt .= $this->encodeTlv('54', $amountStr);
                $insertedAmount = true;
            }

            $rebuilt .= $this->encodeTlv($tagKey, (string) $value);

            if ($tagKey === '53') {
                $rebuilt .= $this->encodeTlv('54', $amountStr);
                $insertedAmount = true;
            }
        }

        if (! $insertedAmount) {
            $rebuilt .= $this->encodeTlv('54', $amountStr);
        }

        $bodyWithCrcPrefix = $rebuilt.'6304';

        return $bodyWithCrcPrefix.$this->calculateCrc16($bodyWithCrcPrefix);
    }

    protected function encodeTlv(string $tag, string $value): string
    {
        $length = str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT);

        return $tag.$length.$value;
    }
}
