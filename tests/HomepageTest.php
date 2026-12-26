<?php

namespace Tests;

class HomepageTest extends BaseTestCase
{
    public function testGetHomepage(): void
    {
        $app = $this->getAppInstance();
        $req = $this->createRequest('GET', '/');
        $response = $app->handle($req);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertStringContainsString('Which cloud do you want to connect?', (string)$response->getBody());
    }

    public function testGetUnknownCloud(): void
    {
        $app = $this->getAppInstance();
        $req = $this->createRequest('GET', '/unknown');
        $response = $app->handle($req);

        $this->assertEquals(200, $response->getStatusCode());
        $expected = json_encode([
            'error' => true,
        'message' => 'Unknown cloud provider',
        ]);
        $this->assertEquals($expected, (string)$response->getBody());
    }

    public function testPostHomepageNotAllowed(): void
    {
        $app = $this->getAppInstance();
        $req = $this->createRequest('POST', '/', json_encode(['test'], JSON_THROW_ON_ERROR));

        $response = $app->handle($req);

        $this->assertEquals(405, $response->getStatusCode());
        $this->assertStringContainsString('Method not allowed', (string)$response->getBody());
    }

    public function testRateLimit(): void
    {
        $app = $this->getAppInstance();
        $req = $this->createRequest('GET', '/');

        for ($i = 0; $i < 5; $i++) {
            $response = $app->handle($req);

            $this->assertEquals(200, $response->getStatusCode());
            $this->assertStringContainsString('Which cloud do you want to connect?', (string)$response->getBody());
        }

        $response = $app->handle($req);

        $this->assertEquals(429, $response->getStatusCode());
        $expected = json_encode([
        'message' => 'API rate limit exceeded',
        ]);
        $this->assertEquals($expected, (string)$response->getBody());
    }
}
