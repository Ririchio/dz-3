<?php

namespace App\Tests\Integration\Service;

use App\Model\Weather;
use App\Service\WeatherService;
use DateTime;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class CacheWeatherServiceTest extends KernelTestCase
{
    private ArrayAdapter $realCache;
    private HttpClientInterface|MockObject $client;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->realCache = new ArrayAdapter();
        $this->client = $this->createMock(HttpClientInterface::class);
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->realCache->clear();

        parent::tearDown();
    }

    #[DataProvider('provideWeathers')]
    public function testGetWeathersWithoutCache(string $rawJson, array $expectedWeathers): void
    {
        $this->client->expects($this->once())
            ->method('request')
            ->willReturn($this->createResponse($rawJson))
        ;

        $weatherService = new WeatherService($this->realCache, $this->client);

        $this->assertEquals($expectedWeathers, $weatherService->getWeather(1, 1));
    }

    #[DataProvider('provideWeathers')]
    public function testGetWeatherWithCache(string $rawJson, array $expectedWeathers): void
    {
        $this->client->expects($this->once())
            ->method('request')
            ->willReturn($this->createResponse($rawJson))
        ;

        $weatherService = new WeatherService($this->realCache, $this->client);

        $this->assertEquals($expectedWeathers, $weatherService->getWeather(1, 1));
        $this->assertEquals($expectedWeathers, $weatherService->getWeather(1, 1));
    }

    public function testClearWeatherCache(): void
    {
        $firstJson = $this->createRawJson('2026-01-01', 10, -10);
        $secondJson = $this->createRawJson('2026-01-02', 20, 5);

        $this->client->expects($this->exactly(2))
            ->method('request')
            ->willReturnOnConsecutiveCalls(
                $this->createResponse($firstJson),
                $this->createResponse($secondJson),
            )
        ;

        $weatherService = new WeatherService($this->realCache, $this->client);

        $this->assertEquals(
            [new Weather(new DateTime('2026-01-01 00:00:00'), 10, -10)],
            $weatherService->getWeather(1, 1)
        );

        $this->assertTrue($weatherService->clearCache());
        $this->assertEquals(
            [new Weather(new DateTime('2026-01-02 00:00:00'), 20, 5)],
            $weatherService->getWeather(1, 1)
        );
    }

    #[DataProvider('provideInvalidStatusCodes')]
    public function testGetWeatherClientReturnInvalidData(int $statusCode): void
    {
        $response = $this->createMock(ResponseInterface::class);
        $response->expects($this->once())
            ->method('getStatusCode')
            ->willReturn($statusCode)
        ;
        $response->expects($this->never())
            ->method('getContent')
        ;

        $this->client->expects($this->once())
            ->method('request')
            ->willReturn($response)
        ;

        $this->expectException(RuntimeException::class);

        $weatherService = new WeatherService($this->realCache, $this->client);
        $weatherService->getWeather(1, 1);
    }

    public function testGetWeatherClientReturnInvalidJson(): void
    {
        $this->client->expects($this->once())
            ->method('request')
            ->willReturn($this->createResponse('invalid-json'))
        ;

        $this->expectException(RuntimeException::class);

        $weatherService = new WeatherService($this->realCache, $this->client);
        $weatherService->getWeather(1, 1);
    }

    public function testGetWeatherClientReturnInvalidForecast(): void
    {
        $this->client->expects($this->once())
            ->method('request')
            ->willReturn($this->createResponse('{"daily": {}}'))
        ;

        $this->expectException(RuntimeException::class);

        $weatherService = new WeatherService($this->realCache, $this->client);
        $weatherService->getWeather(1, 1);
    }

    public static function provideWeathers(): array
    {
        return [
            'firstWeather' => [
                self::createRawJson('2026-01-01', 10, -10),
                [
                    new Weather(new DateTime('2026-01-01 00:00:00'), 10, -10),
                ],
            ],
        ];
    }

    public static function provideInvalidStatusCodes(): array
    {
        return [
            'badRequest' => [400],
            'serverError' => [500],
        ];
    }

    private function createResponse(string $rawJson): ResponseInterface
    {
        $response = $this->createMock(ResponseInterface::class);
        $response->expects($this->once())
            ->method('getStatusCode')
            ->willReturn(200)
        ;
        $response->expects($this->once())
            ->method('getContent')
            ->with(false)
            ->willReturn($rawJson)
        ;

        return $response;
    }

    private static function createRawJson(string $date, float $maxTemp, float $minTemp): string
    {
        return json_encode([
            'daily' => [
                'time' => [$date],
                'temperature_2m_max' => [$maxTemp],
                'temperature_2m_min' => [$minTemp],
            ],
        ]);
    }
}
