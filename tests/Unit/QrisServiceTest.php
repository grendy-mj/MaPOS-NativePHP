<?php

use App\Services\QrisService;

function makeQrisPayload(string $bodyWithoutCrc): string
{
    $service = new QrisService;
    $withPrefix = $bodyWithoutCrc.'6304';

    return $withPrefix.$service->calculateCrc16($withPrefix);
}

test('qris service parses tlv and validates crc16 and merchant tags', function () {
    $service = new QrisService;

    $raw = makeQrisPayload('00020101021126250013ID.CO.BRI.WWW010412345204541153033605802ID5914WARUNG BERKAH 6010YOGYAKARTA');

    $parsed = $service->validateAndParseQris($raw);

    expect($parsed['merchant_name'])->toBe('WARUNG BERKAH');
    expect($parsed['merchant_city'])->toBe('YOGYAKARTA');
    expect($parsed['tags']['00'])->toBe('01');
    expect($parsed['tags']['01'])->toBe('11');
    expect($parsed['tags']['53'])->toBe('360');
});

test('qris service rejects corrupted crc16 checksum', function () {
    $service = new QrisService;

    $valid = makeQrisPayload('00020101021153033605802ID5910TOKO TEST 6007JAKARTA');
    $corrupted = substr($valid, 0, -4).'FFFF';

    expect(fn () => $service->validateAndParseQris($corrupted))
        ->toThrow(InvalidArgumentException::class, 'CRC-16');
});

test('qris service converts static to dynamic and strips tip and prior amount tags', function () {
    $service = new QrisService;

    // Contains prior Tag 54 (amount 1000) and tip tags 55, 56, 57
    $staticWithTip = makeQrisPayload(
        '00020101021153033605404100055020156035005702105802ID5910MAPOS MART6007BANDUNG'
    );

    $dynamic = $service->generateDynamicQris($staticWithTip, 35000);
    $parsed = $service->validateAndParseQris($dynamic);

    expect($parsed['tags']['01'])->toBe('12');
    expect($parsed['tags']['54'])->toBe('35000');
    expect($parsed['tags'])->not->toHaveKeys(['55', '56', '57']);
    expect($dynamic)->toContain('53033605405350005802ID');
});

test('qris service supports large integer amounts and rejects invalid or formatted amounts', function () {
    $service = new QrisService;
    $static = makeQrisPayload('00020101021153033605802ID5910MAPOS MART6007BANDUNG');

    $small = $service->generateDynamicQris($static, 100);
    expect($service->validateAndParseQris($small)['tags']['54'])->toBe('100');

    $large = $service->generateDynamicQris($static, 1500000);
    expect($service->validateAndParseQris($large)['tags']['54'])->toBe('1500000');

    expect(fn () => $service->generateDynamicQris($static, 0))->toThrow(InvalidArgumentException::class);
    expect(fn () => $service->generateDynamicQris($static, -500))->toThrow(InvalidArgumentException::class);
    expect(fn () => $service->generateDynamicQris($static, '35000.00'))->toThrow(InvalidArgumentException::class);
    expect(fn () => $service->generateDynamicQris($static, '35.000'))->toThrow(InvalidArgumentException::class);
});
