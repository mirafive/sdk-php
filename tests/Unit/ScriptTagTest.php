<?php

declare(strict_types=1);

use MiraFive\MiraError;
use MiraFive\ScriptTag;

/**
 * Renders with the problems collected in `$errors`.
 *
 * @param  list<MiraError>  $errors
 */
function tag(array &$errors, mixed ...$options): string
{
    return ScriptTag::render(...[...$options, 'onError' => function (MiraError $error) use (&$errors): void {
        $errors[] = $error;
    }]);
}

it('prints the dashboard snippet for the default host, on the current major', function (): void {
    expect(ScriptTag::render('mira_pk_live_123'))->toBe(<<<'HTML'
        <script>
          window.mira = window.mira || function () {
            (mira.q = mira.q || []).push(arguments);
          };
        </script>
        <script async src="https://cdn.mirafive.io/sdk/v2/mira.js"
          data-host="https://events.mirafive.io"
          data-key="mira_pk_live_123"></script>
        HTML);
});

it('loads the SDK from a self-hosted ingest without data-host', function (): void {
    expect(ScriptTag::render('mira_pk_1', host: 'http://localhost:4500/'))
        ->toContain('<script async src="http://localhost:4500/sdk/v2/mira.js"'."\n".'  data-key="mira_pk_1"></script>');
});

it('adds data-host when the SDK comes from elsewhere', function (): void {
    expect(ScriptTag::render('mira_pk_1', host: 'https://t.example.com', src: 'https://cdn.example.com/mira.js'))
        ->toContain('src="https://cdn.example.com/mira.js"'."\n".'  data-host="https://t.example.com"'."\n".'  data-key="mira_pk_1">');
});

it('prints consent, autocapture, debug and a nonce', function (): void {
    $tag = ScriptTag::render('mira_pk_1', consent: 'analytics', autocapture: ['forms' => false, 'spa' => true, 'outbound' => false], debug: true, nonce: 'n"1');

    expect($tag)->toStartWith('<script nonce="n&quot;1">')
        ->and($tag)->toContain('<script async nonce="n&quot;1" src=')
        ->and($tag)->toEndWith("  data-key=\"mira_pk_1\"\n  data-consent=\"analytics\"\n  data-outbound=\"false\"\n  data-forms=\"false\"\n  data-debug=\"true\"></script>");
});

it('pins a release with Subresource Integrity', function (): void {
    $errors = [];
    $tag = tag($errors, publicKey: 'mira_pk_1', src: 'https://cdn.mirafive.io/sdk/mira@2.5.0.js', integrity: 'sha384-abc', consent: 'shopify');

    expect($tag)->toEndWith(<<<'HTML'
        <script async src="https://cdn.mirafive.io/sdk/mira@2.5.0.js"
          integrity="sha384-abc"
          crossorigin="anonymous"
          data-host="https://events.mirafive.io"
          data-key="mira_pk_1"
          data-consent="shopify"></script>
        HTML)->and($errors)->toBe([]);
});

it('turns off all autocapture', function (): void {
    expect(ScriptTag::render('mira_pk_1', autocapture: false))->toContain('data-autocapture="false"');
});

it('prints nothing without a key', function (): void {
    expect(ScriptTag::render('  '))->toBe('');
});

it('prints nothing for a secret key, a wrong option or a broken host, and reports why', function (): void {
    $errors = [];
    $tags = [
        tag($errors, publicKey: 'mira_sk_live_123'),
        tag($errors, publicKey: 'mira_pk_1', consent: 'yes'),
        tag($errors, publicKey: 'mira_pk_1', autocapture: ['clicks' => false]),
        tag($errors, publicKey: 'mira_pk_1', host: 'events.mirafive.io'),
        tag($errors, publicKey: 'mira_pk_1', integrity: 'sha384-abc'),
    ];

    expect($tags)->toBe(['', '', '', '', ''])
        ->and(messages($errors))->toBe([
            'refused to print a secret key (mira_sk_…) into a page: set MIRAFIVE_PUBLIC_KEY to the public key (mira_pk_…)',
            'script consent must be one of auto, granted, denied, analytics, shopify, got "yes"',
            'script autocapture takes true, false, or booleans for spa, engagement, outbound, downloads, forms',
            'the script host must be an origin such as https://events.mirafive.io, got "events.mirafive.io"',
            'script integrity needs src set to the pinned release\'s own URL (…/sdk/mira@<version>.js)',
        ])
        ->and(array_unique(array_map(static fn (MiraError $error): ?string => $error->reason, $errors)))->toBe(['config']);
});

it('keeps a refused secret key out of the error and its trace', function (): void {
    $errors = [];
    tag($errors, publicKey: 'mira_sk_live_secretTail');

    expect($errors)->toHaveCount(1)
        ->and($errors[0]->getMessage().traced($errors[0], ScriptTag::class))->not->toContain('secretTail');
});

it('never throws, even when the error handler does', function (): void {
    $tag = ScriptTag::render('mira_sk_live_123', onError: static function (): void {
        throw new RuntimeException('handler broke');
    });

    expect($tag)->toBe('');
});

it('escapes attribute values', function (): void {
    expect(ScriptTag::render('mira_pk_"><script>'))->toContain('data-key="mira_pk_&quot;&gt;&lt;script&gt;"');
});
