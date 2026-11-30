<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);

it('keeps the README section equal to the body of AGENT_GUIDE.md', function () use ($root): void {
    $guide = (string) file_get_contents($root.'/AGENT_GUIDE.md');
    $readme = (string) file_get_contents($root.'/README.md');
    $section = "## For AI coding assistants\n\n".substr($guide, (int) strpos($guide, "\n\n") + 2);

    expect(str_ends_with($readme, "\n".$section))->toBeTrue(
        'README.md differs from AGENT_GUIDE.md: edit the guide, then run `composer guide`.',
    );
});

it('ships AGENT_GUIDE.md in the Composer archive', function () use ($root): void {
    expect((string) file_get_contents($root.'/.gitattributes'))->not->toMatch('/^\/?AGENT_GUIDE\.md\s+export-ignore/m');
});
