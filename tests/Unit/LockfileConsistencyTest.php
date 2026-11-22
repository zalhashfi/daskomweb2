<?php

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Bug yang pernah terjadi: dependensi transitif dipin lewat `overrides` di
 * package.json, tetapi bun.lock tidak ikut diperbarui sementara package-lock
 * sudah. Akibatnya `bun install --frozen-lockfile` gagal di CI/container, dan
 * `bun install` biasa menulis ulang bun.lock di dalam repo (bind mount compose).
 *
 * Test ini menjaga agar setiap entri `overrides` menghasilkan versi yang sama
 * di kedua lockfile, dan versi itu memenuhi batas di overrides.
 */
class LockfileConsistencyTest extends TestCase
{
    public function test_bun_lock_matches_npm_lock_for_every_override(): void
    {
        $overrides = json_decode($this->readFile('package.json'), true)['overrides'] ?? [];

        if ($overrides === []) {
            $this->markTestSkipped('package.json tidak mendefinisikan overrides.');
        }

        $bun = $this->versionsFromBunLock($this->readFile('bun.lock'));
        $npm = $this->versionsFromPackageLock($this->readFile('package-lock.json'));

        foreach (array_keys($overrides) as $package) {
            $this->assertArrayHasKey($package, $bun, "{$package} tidak ditemukan di bun.lock.");
            $this->assertArrayHasKey($package, $npm, "{$package} tidak ditemukan di package-lock.json.");

            $this->assertSame(
                $npm[$package],
                $bun[$package],
                "Versi {$package} berbeda: bun.lock={$bun[$package]}, package-lock.json={$npm[$package]}."
            );
        }
    }

    public function test_override_targets_satisfy_the_declared_constraint(): void
    {
        $overrides = json_decode($this->readFile('package.json'), true)['overrides'] ?? [];
        $bun = $this->versionsFromBunLock($this->readFile('bun.lock'));

        foreach ($overrides as $package => $constraint) {
            if (! isset($bun[$package])) {
                continue;
            }

            $this->assertTrue(
                version_compare($bun[$package], $this->minimumVersion($constraint), '>='),
                "bun.lock memilih {$package}@{$bun[$package]} yang tidak memenuhi overrides '{$constraint}'."
            );
        }
    }

    /**
     * bun.lock menuliskan setiap paket sebagai "nama@versi" di dalam array.
     *
     * @return array<string, string>
     */
    private function versionsFromBunLock(string $lockfile): array
    {
        $versions = [];

        preg_match_all('/"([a-z0-9@][a-z0-9._\/-]*)@(\d+\.\d+\.\d+(?:-[a-z0-9.]+)?)"/i', $lockfile, $matches, PREG_SET_ORDER);

        foreach ($matches as [, $name, $version]) {
            if (version_compare($version, $versions[$name] ?? '0.0.0', '>')) {
                $versions[$name] = $version;
            }
        }

        return $versions;
    }

    /**
     * package-lock v2/v3 menyimpan versi di $packages["node_modules/<nama>"]["version"].
     *
     * @return array<string, string>
     */
    private function versionsFromPackageLock(string $lockfile): array
    {
        $decoded = json_decode($lockfile, true);
        $versions = [];

        foreach ($decoded['packages'] ?? [] as $path => $meta) {
            if (! isset($meta['version']) || ! str_contains($path, 'node_modules/')) {
                continue;
            }

            $name = substr($path, strrpos($path, 'node_modules/') + strlen('node_modules/'));

            if ($name === '' || str_contains($name, '/node_modules/')) {
                continue;
            }

            $versions[$name] = $meta['version'];
        }

        return $versions;
    }

    /**
     * Ubah "^3.4.17" / "~3.4.17" / "3.4.17" menjadi "3.4.17".
     */
    private function minimumVersion(string $constraint): string
    {
        return ltrim($constraint, '^~>=< ');
    }

    private function readFile(string $path): string
    {
        $absolute = base_path($path);

        $this->assertFileExists($absolute);

        return file_get_contents($absolute);
    }
}
