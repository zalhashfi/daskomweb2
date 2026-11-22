<?php

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Bug yang pernah terjadi: penjaga opsi PDO membandingkan
 * env('MYSQL_ATTR_SSL_CA') dengan $options[$expected] ?? null. Ketika env tidak
 * diset (kondisi normal di CI maupun mesin developer), kedua sisi bernilai null
 * sehingga assertion lulus tanpa membuktikan apa pun.
 *
 * Invariant yang benar hanya satu: bila MYSQL_ATTR_SSL_CA diisi, konfigurasi
 * database harus meneruskan nilai itu pada kunci konstanta PDO versi PHP aktif.
 * Tanpa env, array_filter() memang membuang kunci — itu perilaku yang benar,
 * bukan cacat.
 */
class DatabaseOptionGuardTest extends TestCase
{
    public function test_option_reads_the_value_from_the_environment(): void
    {
        if (! extension_loaded('pdo_mysql')) {
            $this->markTestSkipped('pdo_mysql tidak tersedia.');
        }

        $marker = '/tmp/probe-'.uniqid().'.pem';
        putenv("MYSQL_ATTR_SSL_CA={$marker}");
        $_ENV['MYSQL_ATTR_SSL_CA'] = $marker;
        $_SERVER['MYSQL_ATTR_SSL_CA'] = $marker;

        try {
            $fresh = require config_path('database.php');

            $expected = class_exists(\Pdo\Mysql::class)
                ? (new \ReflectionClass(\Pdo\Mysql::class))->getConstant('ATTR_SSL_CA')
                : constant('PDO::MYSQL_ATTR_SSL_CA');

            $this->assertNotSame(
                constant('PDO::MYSQL_ATTR_SSL_CA'),
                'x',
                'Sanity: konstanta lama harus tetap dapat dibaca di PHP ini.'
            );

            foreach (['mysql', 'mariadb'] as $connection) {
                $this->assertSame(
                    $marker,
                    $fresh['connections'][$connection]['options'][$expected] ?? null,
                    "Koneksi {$connection} tidak meneruskan MYSQL_ATTR_SSL_CA dari environment."
                );
            }
        } finally {
            putenv('MYSQL_ATTR_SSL_CA');
            unset($_ENV['MYSQL_ATTR_SSL_CA'], $_SERVER['MYSQL_ATTR_SSL_CA']);
        }
    }

    public function test_option_key_is_dropped_when_the_environment_is_empty(): void
    {
        if (! extension_loaded('pdo_mysql')) {
            $this->markTestSkipped('pdo_mysql tidak tersedia.');
        }

        $this->assertNull(
            env('MYSQL_ATTR_SSL_CA'),
            'Prasyarat test: MYSQL_ATTR_SSL_CA harus kosong.'
        );

        $expected = class_exists(\Pdo\Mysql::class)
            ? (new \ReflectionClass(\Pdo\Mysql::class))->getConstant('ATTR_SSL_CA')
            : constant('PDO::MYSQL_ATTR_SSL_CA');

        // array_filter() membuang nilai null secara sengaja: PDO tidak boleh
        // menerima opsi dengan nilai null. Assertion ini mengunci perilaku itu
        // supaya penjaga tidak diam-diam menghapus array_filter().
        $this->assertArrayNotHasKey(
            $expected,
            config('database.connections.mysql.options'),
            'Tanpa MYSQL_ATTR_SSL_CA, kunci opsi harus dibuang.'
        );
    }
}
