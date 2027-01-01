<?php

namespace Dazamate\SurrealGraphSync\Tests\Client;

use Dazamate\SurrealGraphSync\Client\SurrealHttpClient;
use phpmock\MockBuilder;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * Verifies SurrealHttpClient configures a bounded connect timeout
 * (CURLOPT_CONNECTTIMEOUT = 2) alongside CURLOPT_TIMEOUT so an unreachable
 * SurrealDB never stalls WordPress plugins_loaded for 30 seconds.
 */
class SurrealHttpClientTest extends TestCase {
    public function testDefaultTimeouts(): void {
        $this->assertSame( 2, SurrealHttpClient::DEFAULT_CONNECT_TIMEOUT );
        $this->assertSame( 30, SurrealHttpClient::DEFAULT_TIMEOUT );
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
}
