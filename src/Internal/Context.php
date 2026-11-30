<?php

declare(strict_types=1);

namespace MiraFive\Internal;

use MiraFive\Mira;
use MiraFive\MiraError;
use stdClass;

/**
 * @internal The event's `context` on the wire. Only known fields with usable values are kept, cut to
 * the ingest's limits; an invalid location or IP address would make the ingest reject the whole
 * event, so only that field is dropped, and reported.
 */
final class Context
{
    /** @var array<string, int> */
    private const array PAGE = ['url' => 4096, 'referrer' => 4096, 'title' => 2048];

    /** @var array<string, int> */
    private const array APP = ['name' => 2048, 'version' => 2048, 'build' => 2048, 'namespace' => 2048];

    /** @var array<string, array{0: string, 1: int}> */
    private const array FIELDS = [
        'userAgent' => ['user_agent', 1024],
        'user_agent' => ['user_agent', 1024],
        'locale' => ['locale', 35],
        'timezone' => ['timezone', 64],
    ];

    private const int MAX_IP = 45;

    /**
     * @param  array<array-key, mixed>  $given  ip, userAgent, page, app, locale, timezone, location
     */
    public static function build(array $given, string $event, Reporter $reporter): stdClass
    {
        $context = new stdClass;
        $context->library = (object) ['name' => Mira::LIBRARY, 'version' => Mira::VERSION];

        $ip = $given['ip'] ?? null;

        if (is_string($ip) && $ip !== '') {
            // A cut address would be someone else's.
            if (strlen($ip) <= self::MAX_IP) {
                $context->ip = Text::valid($ip);
            } else {
                $reporter->report(new MiraError("{$event}: context.ip dropped (at most ".self::MAX_IP.' characters)'));
            }
        }

        foreach (self::FIELDS as $field => [$wire, $max]) {
            $value = $given[$field] ?? null;

            if (is_string($value) && $value !== '') {
                $context->{$wire} = Text::cut($value, $max);
            }
        }

        foreach (['page' => self::PAGE, 'app' => self::APP] as $field => $keys) {
            $part = self::strings($given[$field] ?? null, $keys);

            if ($part !== null) {
                $context->{$field} = $part;
            }
        }

        $location = $given['location'] ?? null;

        if ($location !== null) {
            if (self::validLocation($location)) {
                /** @var array{latitude: int|float, longitude: int|float} $location */
                $context->location = (object) ['latitude' => $location['latitude'], 'longitude' => $location['longitude']];
            } else {
                $reporter->report(new MiraError("{$event}: location dropped (latitude -90..90, longitude -180..180)"));
            }
        }

        return $context;
    }

    /**
     * @param  array<string, int>  $limits
     */
    private static function strings(mixed $value, array $limits): ?stdClass
    {
        if (! is_array($value)) {
            return null;
        }

        $part = new stdClass;

        foreach ($limits as $key => $max) {
            if (is_string($value[$key] ?? null) && $value[$key] !== '') {
                $part->{$key} = Text::cut($value[$key], $max);
            }
        }

        return get_object_vars($part) === [] ? null : $part;
    }

    private static function validLocation(mixed $value): bool
    {
        if (! is_array($value)) {
            return false;
        }

        $latitude = $value['latitude'] ?? null;
        $longitude = $value['longitude'] ?? null;

        return (is_int($latitude) || is_float($latitude)) && (is_int($longitude) || is_float($longitude))
            && is_finite((float) $latitude) && is_finite((float) $longitude)
            && abs($latitude) <= 90 && abs($longitude) <= 180;
    }
}
