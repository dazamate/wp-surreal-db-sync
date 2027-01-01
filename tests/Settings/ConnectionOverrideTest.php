<?php

namespace Dazamate\SurrealGraphSync\Tests\Settings;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Dazamate\SurrealGraphSync\Settings\AdminSettings;
use Dazamate\SurrealGraphSync\SurrealDBConnection;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * Unit coverage for SURREAL_SYNC_{ADDRESS,PORT,PROTOCOL} environment variable
 * and PHP constant overrides, plus backwards-compatible wp_options fallback.
 */
class ConnectionOverrideTest extends TestCase {
    /** @var array<string, string> */
    private array $baseOptions = [
        'db_protocol'  => 'http',
        'db_address'   => '127.0.0.1',
        'db_port'      => '8000',
        'db_username'  => 'root',
        'db_password'  => 'secret',
        'db_namespace' => 'wp',
        'db_name'      => 'main',
    ];

    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->clearEnv();

        Functions\when( 'get_option' )->justReturn( $this->baseOptions );
        Functions\when( 'wp_parse_args' )->alias(
            static fn( array $args, array $defaults = [] ): array => array_merge( $defaults, $args )
        );
    }

    protected function tearDown(): void {
        $this->clearEnv();
        Monkey\tearDown();
        parent::tearDown();
    }

    private function clearEnv(): void {
        putenv( 'SURREAL_SYNC_ADDRESS' );
        putenv( 'SURREAL_SYNC_PORT' );
        putenv( 'SURREAL_SYNC_PROTOCOL' );
    }

    public function testFallsBackToWpOptionsWhenOverridesUnset(): void {
        $this->assertSame( [], AdminSettings::get_env_overrides() );
        $this->assertSame( $this->baseOptions, SurrealDBConnection::resolve_connection_settings() );
    }

    public function testEmptyAndWhitespaceEnvVarsAreIgnored(): void {
        putenv( 'SURREAL_SYNC_ADDRESS=' );
        putenv( 'SURREAL_SYNC_PORT=   ' );
        putenv( 'SURREAL_SYNC_PROTOCOL=' );

        $this->assertSame( [], AdminSettings::get_env_overrides() );
        $this->assertSame( $this->baseOptions, SurrealDBConnection::resolve_connection_settings() );
    }

    public function testEnvVarsOverrideAddressPortAndProtocol(): void {
        putenv( 'SURREAL_SYNC_ADDRESS= surrealdb ' );
        putenv( 'SURREAL_SYNC_PORT=8443' );
        putenv( 'SURREAL_SYNC_PROTOCOL=https' );

        $resolved = SurrealDBConnection::resolve_connection_settings();

        $this->assertSame( 'https', $resolved['db_protocol'] );
        $this->assertSame( 'surrealdb', $resolved['db_address'] );
        $this->assertSame( '8443', $resolved['db_port'] );
        // Unoverridden credentials remain untouched.
        $this->assertSame( 'root', $resolved['db_username'] );
        $this->assertSame( 'secret', $resolved['db_password'] );
        $this->assertSame( 'wp', $resolved['db_namespace'] );
        $this->assertSame( 'main', $resolved['db_name'] );
    }

    public function testPartialEnvOverrideKeepsOtherOptionValues(): void {
        putenv( 'SURREAL_SYNC_ADDRESS=surrealdb.internal' );

        $resolved = SurrealDBConnection::resolve_connection_settings();

        $this->assertSame( 'http', $resolved['db_protocol'] );
        $this->assertSame( 'surrealdb.internal', $resolved['db_address'] );
        $this->assertSame( '8000', $resolved['db_port'] );

        $overrides = AdminSettings::get_env_overrides();
        $this->assertSame(
            [
                'db_address' => [
                    'name'  => 'SURREAL_SYNC_ADDRESS',
                    'value' => 'surrealdb.internal',
                ],
            ],
            $overrides
        );
    }

    #[RunInSeparateProcess]
    public function testPhpConstantsOverrideWhenEnvUnsetAndEnvWinsOverConstant(): void {
        define( 'SURREAL_SYNC_ADDRESS', 'const-host' );
        define( 'SURREAL_SYNC_PORT', 9000 );
        define( 'SURREAL_SYNC_PROTOCOL', 'https' );

        // With env vars unset, constants apply.
        $fromConstants = SurrealDBConnection::resolve_connection_settings();
        $this->assertSame( 'https', $fromConstants['db_protocol'] );
        $this->assertSame( 'const-host', $fromConstants['db_address'] );
        $this->assertSame( '9000', $fromConstants['db_port'] );

        // Non-empty env var takes precedence over constant.
        putenv( 'SURREAL_SYNC_ADDRESS=env-host' );
        putenv( 'SURREAL_SYNC_PORT=' );

        $mixed = SurrealDBConnection::resolve_connection_settings();
        $this->assertSame( 'env-host', $mixed['db_address'] );
        $this->assertSame( '9000', $mixed['db_port'] );
        $this->assertSame( 'https', $mixed['db_protocol'] );
    }
}
