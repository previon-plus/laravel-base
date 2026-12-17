<?php

declare(strict_types=1);

use Previon\LaravelBase\Testing\TestDatabaseName;

beforeEach(function () {
    $this->sandbox = sys_get_temp_dir().'/test-database-name-'.bin2hex(random_bytes(4));
    mkdir($this->sandbox);

    $this->mainCheckout = function (): string {
        $root = $this->sandbox.'/project';
        mkdir($root.'/.git', recursive: true);

        return $root;
    };

    $this->worktree = function (string $folder): string {
        $root = $this->sandbox.'/worktrees/'.$folder;
        mkdir($root, recursive: true);
        file_put_contents($root.'/.git', "gitdir: /elsewhere\n");

        return $root;
    };
});

afterEach(function () {
    exec('rm -rf '.escapeshellarg($this->sandbox));
});

it('uses the shared testing database in the main checkout', function () {
    expect(TestDatabaseName::resolve(null, ($this->mainCheckout)()))->toBe('testing');
});

it('names the database of a worktree after its folder', function () {
    expect(TestDatabaseName::resolve(null, ($this->worktree)('relation_managers_ux')))->toBe('testing_relation_managers_ux');
});

it('prefers the environment variable over the worktree name', function () {
    expect(TestDatabaseName::resolve('testing_override', ($this->worktree)('relation_managers_ux')))->toBe('testing_override');
});

it('ignores an empty environment variable', function () {
    expect(TestDatabaseName::resolve('', ($this->mainCheckout)()))->toBe('testing');
});

it('reduces the worktree name to lowercase letters, digits and underscores', function () {
    expect(TestDatabaseName::resolve(null, ($this->worktree)('Agent-A0979--fix.UI-')))->toBe('testing_agent_a0979_fix_ui');
});

it('leaves room for the parallel suffix in a long worktree name and keeps it unique', function () {
    $first = TestDatabaseName::resolve(null, ($this->worktree)(str_repeat('a', 80).'_first'));
    $second = TestDatabaseName::resolve(null, ($this->worktree)(str_repeat('a', 80).'_second'));

    expect(strlen($first.'_test_99'))->toBeLessThanOrEqual(64)
        ->and($first)->not->toBe($second)
        ->and($first)->toMatch('/^testing_[a-z0-9_]+$/');
});

it('rejects a name outside the testing namespace', function () {
    TestDatabaseName::resolve('lagoon', ($this->mainCheckout)());
})->throws(InvalidArgumentException::class, 'lagoon');

it('rejects a testing name with unsafe characters', function () {
    TestDatabaseName::resolve('testing`; DROP DATABASE lagoon', ($this->mainCheckout)());
})->throws(InvalidArgumentException::class);
