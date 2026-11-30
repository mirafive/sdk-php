<?php

declare(strict_types=1);

/**
 * Writes the README's last section, "For AI coding assistants", from AGENT_GUIDE.md: the guide's
 * body (everything after its H1 and the blank line) under the section heading.
 *
 *     composer guide
 */
$root = dirname(__DIR__);
$heading = "## For AI coding assistants\n\n";

$guide = (string) file_get_contents($root.'/AGENT_GUIDE.md');
$body = substr($guide, (int) strpos($guide, "\n\n") + 2);

$readme = (string) file_get_contents($root.'/README.md');
$start = strpos($readme, $heading);
if ($start === false) {
    fwrite(STDERR, "README.md has no section \"For AI coding assistants\".\n");
    exit(1);
}

file_put_contents($root.'/README.md', substr($readme, 0, $start).$heading.$body);
