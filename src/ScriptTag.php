<?php

declare(strict_types=1);

namespace MiraFive;

use MiraFive\Internal\Reporter;
use Throwable;

/**
 * The browser script tag, exactly as the MIRA FIVE dashboard shows it: a stub that queues calls made
 * before the SDK has loaded, then the SDK with the project's public key. The Blade directive and the
 * Twig function print this.
 *
 * It never throws into the page: a secret key, an unknown option or a broken URL prints nothing and
 * goes to `onError`, else `error_log()`, as a `MiraError` with the reason `config`.
 */
final class ScriptTag
{
    /** The path of the web SDK's current major on an ingest: fixes arrive, breaking releases do not. */
    public const string SDK_PATH = '/sdk/v2/mira.js';

    /** Where pages load the web SDK from when events go to the default host. */
    public const string DEFAULT_SRC = 'https://cdn.mirafive.io'.self::SDK_PATH;

    /** `shopify` follows Shopify's consent on a storefront (the theme app embed sets it). */
    public const array CONSENT = ['auto', 'granted', 'denied', 'analytics', 'shopify'];

    /** The parts of autocapture a page can turn off, as `data-*` attributes. */
    public const array AUTOCAPTURE = ['spa', 'engagement', 'outbound', 'downloads', 'forms'];

    private const string STUB = <<<'JS'
          window.mira = window.mira || function () {
            (mira.q = mira.q || []).push(arguments);
          };
        JS;

    /**
     * @param  string  $publicKey  the project's public key (`mira_pk_…`); an empty key prints nothing
     * @param  string|null  $host  the ingest origin; default https://events.mirafive.io
     * @param  string|null  $src  where the SDK loads from; default the CDN for the default host, else `{host}/sdk/v2/mira.js`
     * @param  string  $consent  auto (default) follows the consent banner (CMP); analytics: analytics yes, marketing no; shopify on a Shopify storefront
     * @param  bool|array<string, bool>  $autocapture  false turns off all automatic events; or turn off parts: ['forms' => false]
     * @param  bool  $debug  logs what the SDK does to the browser console
     * @param  string|null  $nonce  a CSP nonce for both tags
     * @param  string|null  $integrity  Subresource Integrity (`sha384-…`) of a pinned release: needs `src` set to that release's own URL (`…/sdk/mira@2.5.0.js`), as the dashboard's "Pin this version" shows both
     * @param  (callable(MiraError): void)|null  $onError  receives the reason nothing was printed
     */
    public static function render(
        string $publicKey,
        ?string $host = null,
        ?string $src = null,
        string $consent = 'auto',
        bool|array $autocapture = true,
        bool $debug = false,
        ?string $nonce = null,
        ?string $integrity = null,
        ?callable $onError = null,
    ): string {
        $key = trim($publicKey);
        // Traces record a parameter's current value: a secret key must not reach the logs through one.
        $publicKey = '';

        try {
            return self::tag($key, $host, $src, $consent, $autocapture, $debug, $nonce, $integrity);
        } catch (Throwable $exception) {
            $error = $exception instanceof MiraError
                ? $exception
                : new MiraError('the script tag was not printed: '.$exception->getMessage(), reason: 'config', previous: $exception);
            (new Reporter($onError === null ? null : $onError(...)))->report($error);

            return '';
        }
    }

    /** Whether a key is a secret key, which must never be printed into a page. */
    public static function isSecretKey(string $key): bool
    {
        return str_starts_with(trim($key), Mira::SECRET_KEY_PREFIX);
    }

    /**
     * @param  bool|array<array-key, mixed>  $autocapture
     *
     * @throws MiraError
     */
    private static function tag(
        string $key,
        ?string $host,
        ?string $src,
        string $consent,
        bool|array $autocapture,
        bool $debug,
        ?string $nonce,
        ?string $integrity,
    ): string {
        if ($key === '') {
            return '';
        }

        if (str_starts_with($key, Mira::SECRET_KEY_PREFIX)) {
            $key = '';

            throw self::problem('refused to print a secret key (mira_sk_…) into a page: set MIRAFIVE_PUBLIC_KEY to the public key (mira_pk_…)');
        }

        if (! in_array($consent, self::CONSENT, true)) {
            throw self::problem('script consent must be one of '.implode(', ', self::CONSENT).", got \"{$consent}\"");
        }

        $host = rtrim(trim((string) $host), '/');
        $host = $host === '' ? Mira::DEFAULT_HOST : $host;

        if (preg_match('#^https?://[^/\s"\'<>]+$#i', $host) !== 1) {
            throw self::problem("the script host must be an origin such as https://events.mirafive.io, got \"{$host}\"");
        }

        $src = trim((string) $src);
        $pinned = $src !== '';
        $src = $pinned ? $src : ($host === Mira::DEFAULT_HOST ? self::DEFAULT_SRC : $host.self::SDK_PATH);

        $integrity = trim((string) $integrity);

        // A moving URL serves new bytes with every release, and the browser would then refuse the script.
        if ($integrity !== '' && ! $pinned) {
            throw self::problem('script integrity needs src set to the pinned release\'s own URL (…/sdk/mira@<version>.js)');
        }

        $nonce = $nonce === null || $nonce === '' ? '' : ' nonce="'.self::escape($nonce).'"';
        $attributes = [];

        if ($integrity !== '') {
            $attributes['integrity'] = $integrity;
            $attributes['crossorigin'] = 'anonymous';
        }

        if (self::origin($src) !== self::origin($host)) {
            $attributes['data-host'] = $host;
        }

        $attributes['data-key'] = $key;

        if ($consent !== 'auto') {
            $attributes['data-consent'] = $consent;
        }

        foreach (self::autocapture($autocapture) as $name) {
            $attributes["data-{$name}"] = 'false';
        }

        if ($debug) {
            $attributes['data-debug'] = 'true';
        }

        $lines = '';

        foreach ($attributes as $name => $value) {
            $lines .= "\n  {$name}=\"".self::escape($value).'"';
        }

        return "<script{$nonce}>\n".self::STUB."\n</script>\n<script async{$nonce} src=\"".self::escape($src).'"'.$lines.'></script>';
    }

    /**
     * The autocapture attributes to print, each one turned off.
     *
     * @param  bool|array<array-key, mixed>  $autocapture
     * @return list<string>
     *
     * @throws MiraError
     */
    private static function autocapture(bool|array $autocapture): array
    {
        if ($autocapture === true) {
            return [];
        }

        if ($autocapture === false) {
            return ['autocapture'];
        }

        foreach ($autocapture as $part => $on) {
            if (! in_array($part, self::AUTOCAPTURE, true) || ! is_bool($on)) {
                throw self::problem('script autocapture takes true, false, or booleans for '.implode(', ', self::AUTOCAPTURE));
            }
        }

        // In a fixed order, so the tag does not change with the order of the options.
        return array_values(array_filter(self::AUTOCAPTURE, static fn (string $part): bool => ($autocapture[$part] ?? true) === false));
    }

    private static function origin(string $url): string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return $url;
        }

        return strtolower($parts['scheme'].'://'.$parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    private static function problem(string $message): MiraError
    {
        return new MiraError($message, reason: 'config');
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
