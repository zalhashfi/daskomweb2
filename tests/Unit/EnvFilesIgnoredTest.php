<?php

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Bug yang pernah terjadi: `.env.docker` berisi APP_KEY dan password database,
 * tetapi `.gitignore` repo hanya mencakup `.env`, `.env.backup`, dan
 * `.env.production`. Di mesin yang tidak punya global gitignore, `git add
 * .env.docker` lolos dan kredensial ikut ter-commit.
 *
 * Test ini menjaga agar setiap file `.env.*` yang ada di root repo benar-benar
 * diabaikan oleh `.gitignore` repo, dengan pengecualian template `.env.example`.
 */
class EnvFilesIgnoredTest extends TestCase
{
    /**
     * File env yang sengaja boleh di-commit (template tanpa nilai rahasia).
     *
     * @var list<string>
     */
    private const ALLOWED_TRACKED = ['.env.example'];

    public function test_every_root_env_file_is_ignored_by_the_repository(): void
    {
        $envFiles = glob(base_path('.env*')) ?: [];

        $this->assertNotEmpty($envFiles, 'Tidak ada file .env* di root repo untuk diperiksa.');

        $ignored = $this->gitIgnoredNames();
        $offenders = [];

        foreach ($envFiles as $file) {
            $name = basename($file);

            if (in_array($name, self::ALLOWED_TRACKED, true)) {
                continue;
            }

            if (! in_array($name, $ignored, true)) {
                $offenders[] = $name;
            }
        }

        $this->assertSame(
            [],
            $offenders,
            'File env berikut tidak diabaikan oleh .gitignore repo: '.implode(', ', $offenders)
        );
    }

    public function test_env_example_stays_committable(): void
    {
        $ignored = $this->gitIgnoredNames();

        $this->assertNotContains(
            '.env.example',
            $ignored,
            '.env.example harus tetap bisa di-commit sebagai template.'
        );
    }

    /**
     * Nama file yang diabaikan menurut .gitignore repo saja (global gitignore
     * milik mesin developer sengaja tidak dipakai, karena tidak ikut repo).
     *
     * @return list<string>
     */
    private function gitIgnoredNames(): array
    {
        $candidates = array_map('basename', glob(base_path('.env*')) ?: []);
        $candidates[] = '.env.example';

        $process = proc_open(
            ['git', '-c', 'core.excludesFile=', 'check-ignore', '--no-index', '--stdin'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            base_path(),
        );

        $this->assertIsResource($process, 'Tidak dapat menjalankan git.');

        fwrite($pipes[0], implode("\n", $candidates)."\n");
        fclose($pipes[0]);

        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        return array_values(array_filter(array_map('trim', explode("\n", $output))));
    }
}
