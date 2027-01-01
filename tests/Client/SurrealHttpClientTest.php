<?php

namespace Dazamate\SurrealGraphSync\Tests\Client;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Dazamate\SurrealGraphSync\Client\SurrealHttpClient;
use Dazamate\SurrealGraphSync\SurrealDBConnection;
use phpmock\MockBuilder;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * Verifies SurrealHttpClient configures bounded timeouts: a short boot probe
 * timeout (connect=2s, total=3s) on plugins_loaded and the standard query
 * timeout (connect=2s, total=30s) for post-boot sync operations.
 */
class SurrealHttpClientTest extends TestCase {
    public function testDefaultTimeouts(): void {
        $this->assertSame( 2, SurrealHttpClient::DEFAULT_CONNECT_TIMEOUT );
        $this->assertSame( 30, SurrealHttpClient::DEFAULT_TIMEOUT );
        $this->assertSame( 3, SurrealDBConnection::BOOT_PROBE_TIMEOUT );
    }

    #[RunInSeparateProcess]
    public function testCurlRequestSetsBoundedConnectTimeout(): void {
        $capturedOptions = [];

        $setoptMock = ( new MockBuilder() )
            ->setNamespace( 'Dazamate\\SurrealGraphSync\\Client' )
            ->setName( 'curl_setopt_array' )
            ->setFunction(
                static function ( $handle, array $options ) use ( &$capturedOptions ): bool {
                    $capturedOptions = $options;
                    return true;
                }
            )
            ->build();

        $execMock = ( new MockBuilder() )
            ->setNamespace( 'Dazamate\\SurrealGraphSync\\Client' )
            ->setName( 'curl_exec' )
            ->setFunction(
                static fn(): string => json_encode( [ [ 'status' => 'OK', 'result' => [] ] ] )
            )
            ->build();

        $errnoMock = ( new MockBuilder() )
            ->setNamespace( 'Dazamate\\SurrealGraphSync\\Client' )
            ->setName( 'curl_errno' )
            ->setFunction( static fn(): int => 0 )
            ->build();

        $infoMock = ( new MockBuilder() )
            ->setNamespace( 'Dazamate\\SurrealGraphSync\\Client' )
            ->setName( 'curl_getinfo' )
            ->setFunction( static fn(): int => 200 )
            ->build();

        $setoptMock->enable();
        $execMock->enable();
        $errnoMock->enable();
        $infoMock->enable();

        try {
            $client = new SurrealHttpClient( 'http://surrealdb:8000', 'wp', 'main' );
            $client->query( 'INFO FOR DB;' );
        } finally {
            $setoptMock->disable();
            $execMock->disable();
            $errnoMock->disable();
            $infoMock->disable();
        }

        $this->assertArrayHasKey( CURLOPT_CONNECTTIMEOUT, $capturedOptions );
        $this->assertSame( 2, $capturedOptions[ CURLOPT_CONNECTTIMEOUT ] );
        $this->assertArrayHasKey( CURLOPT_TIMEOUT, $capturedOptions );
        $this->assertSame( 30, $capturedOptions[ CURLOPT_TIMEOUT ] );
    }

    #[RunInSeparateProcess]
    public function testSetTimeoutUpdatesSubsequentCurlRequests(): void {
        $capturedCalls = [];

        $setoptMock = ( new MockBuilder() )
            ->setNamespace( 'Dazamate\\SurrealGraphSync\\Client' )
            ->setName( 'curl_setopt_array' )
            ->setFunction(
                static function ( $handle, array $options ) use ( &$capturedCalls ): bool {
                    $capturedCalls[] = $options;
                    return true;
                }
            )
            ->build();

        $execMock = ( new MockBuilder() )
            ->setNamespace( 'Dazamate\\SurrealGraphSync\\Client' )
            ->setName( 'curl_exec' )
            ->setFunction(
                static fn(): string => json_encode( [ [ 'status' => 'OK', 'result' => [] ] ] )
            )
            ->build();

        $errnoMock = ( new MockBuilder() )
            ->setNamespace( 'Dazamate\\SurrealGraphSync\\Client' )
            ->setName( 'curl_errno' )
            ->setFunction( static fn(): int => 0 )
            ->build();

        $infoMock = ( new MockBuilder() )
            ->setNamespace( 'Dazamate\\SurrealGraphSync\\Client' )
            ->setName( 'curl_getinfo' )
            ->setFunction( static fn(): int => 200 )
            ->build();

        $setoptMock->enable();
        $execMock->enable();
        $errnoMock->enable();
        $infoMock->enable();

        try {
            $client = new SurrealHttpClient(
                'http://surrealdb:8000',
                'wp',
                'main',
                SurrealHttpClient::DEFAULT_CONNECT_TIMEOUT,
                3
            );
            $client->query( 'INFO FOR DB;' );
            $client->set_timeout( SurrealHttpClient::DEFAULT_TIMEOUT );
            $client->query( 'SELECT * FROM post;' );
        } finally {
            $setoptMock->disable();
            $execMock->disable();
            $errnoMock->disable();
            $infoMock->disable();
        }

        $this->assertCount( 2, $capturedCalls );
        $this->assertSame( 2, $capturedCalls[0][ CURLOPT_CONNECTTIMEOUT ] );
        $this->assertSame( 3, $capturedCalls[0][ CURLOPT_TIMEOUT ] );
        $this->assertSame( 2, $capturedCalls[1][ CURLOPT_CONNECTTIMEOUT ] );
        $this->assertSame( 30, $capturedCalls[1][ CURLOPT_TIMEOUT ] );
    }

    #[RunInSeparateProcess]
    public function testBootProbeUsesShortTimeoutThenRestoresDefaultQueryTimeout(): void {
        Monkey\setUp();
        putenv( 'SURREAL_SYNC_ADDRESS' );
        putenv( 'SURREAL_SYNC_PORT' );
        putenv( 'SURREAL_SYNC_PROTOCOL' );

        Functions\when( 'get_option' )->justReturn( [
            'db_protocol'  => 'http',
            'db_address'   => 'surrealdb',
            'db_port'      => '8000',
            'db_username'  => 'root',
            'db_password'  => 'secret',
            'db_namespace' => 'wp',
            'db_name'      => 'main',
        ] );
        Functions\when( 'wp_parse_args' )->alias(
            static fn( array $args, array $defaults = [] ): array => array_merge( $defaults, $args )
        );

        $capturedCalls = [];
        $responses     = [
            json_encode( [ 'token' => 'test-jwt-token' ] ),
            json_encode( [ [ 'status' => 'OK', 'result' => [] ] ] ),
            json_encode( [ [ 'status' => 'OK', 'result' => [] ] ] ),
        ];

        $setoptMock = ( new MockBuilder() )
            ->setNamespace( 'Dazamate\\SurrealGraphSync\\Client' )
            ->setName( 'curl_setopt_array' )
            ->setFunction(
                static function ( $handle, array $options ) use ( &$capturedCalls ): bool {
                    $capturedCalls[] = $options;
                    return true;
                }
            )
            ->build();

        $execMock = ( new MockBuilder() )
            ->setNamespace( 'Dazamate\\SurrealGraphSync\\Client' )
            ->setName( 'curl_exec' )
            ->setFunction(
                static function () use ( &$responses ): string {
                    return (string) array_shift( $responses );
                }
            )
            ->build();

        $errnoMock = ( new MockBuilder() )
            ->setNamespace( 'Dazamate\\SurrealGraphSync\\Client' )
            ->setName( 'curl_errno' )
            ->setFunction( static fn(): int => 0 )
            ->build();

        $infoMock = ( new MockBuilder() )
            ->setNamespace( 'Dazamate\\SurrealGraphSync\\Client' )
            ->setName( 'curl_getinfo' )
            ->setFunction( static fn(): int => 200 )
            ->build();

        $setoptMock->enable();
        $execMock->enable();
        $errnoMock->enable();
        $infoMock->enable();

        try {
            $connected = SurrealDBConnection::init_db_connection();
            $this->assertTrue( $connected );

            $conn = SurrealDBConnection::get_surreal_db_conn();
            $this->assertInstanceOf( SurrealHttpClient::class, $conn );
            $conn->query( 'SELECT * FROM post;' );
        } finally {
            $setoptMock->disable();
            $execMock->disable();
            $errnoMock->disable();
            $infoMock->disable();
            Monkey\tearDown();
        }

        // Call 0: /signin (boot probe), Call 1: INFO FOR DB; (boot probe), Call 2: post-boot sync query.
        $this->assertCount( 3, $capturedCalls );

        // Boot probe requests use short total timeout (3s) + connect timeout (2s).
        $this->assertSame( 2, $capturedCalls[0][ CURLOPT_CONNECTTIMEOUT ] );
        $this->assertSame( 3, $capturedCalls[0][ CURLOPT_TIMEOUT ] );
        $this->assertSame( 2, $capturedCalls[1][ CURLOPT_CONNECTTIMEOUT ] );
        $this->assertSame( 3, $capturedCalls[1][ CURLOPT_TIMEOUT ] );

        // Post-boot sync queries restore the 30s total timeout while keeping 2s connect timeout.
        $this->assertSame( 2, $capturedCalls[2][ CURLOPT_CONNECTTIMEOUT ] );
        $this->assertSame( 30, $capturedCalls[2][ CURLOPT_TIMEOUT ] );
    }
}
