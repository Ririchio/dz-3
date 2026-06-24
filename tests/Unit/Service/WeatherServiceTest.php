<?php

namespace App\Tests\Unit\Service;

use App\Model\Weather;
use App\Service\WeatherService;
use DateInterval;
use DateTime;
use Override;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class WeatherServiceTest extends TestCase
{
    private CacheItemPoolInterface|MockObject $cache;
    private HttpClientInterface|MockObject $client;
    private WeatherService $weatherService;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->cache = $this->createMock(CacheItemPoolInterface::class);
        $this->client = $this->createMock(HttpClientInterface::class);
        $this->weatherService = new WeatherService($this->cache, $this->client);
    }

    public function testGetWeatherReturnsCachedValue(): void
    {
        $expectedWeathers = [
            new Weather(new DateTime('2026-01-01 00:00:00'), 10, -10),
        ];

        $cacheItem = $this->createMock(CacheItemInterface::class);
        $cacheItem->expects($this->once())
            ->method('isHit')
            ->willReturn(true)
        ;
        $cacheItem->expects($this->once())
            ->method('get')
            ->willReturn($expectedWeathers)
        ;

        $this->cache->expects($this->once())
            ->method('getItem')
            ->with('weather.1.1.10.0')
            ->willReturn($cacheItem)
        ;
        $this->cache->expects($this->never())
            ->method('save')
        ;
        $this->client->expects($this->never())
            ->method('request')
        ;

        $this->assertEquals($expectedWeathers, $this->weatherService->getWeather(1, 1));
    }

    public function testGetWeatherFetchesAndSavesForecast(): void
    {
        $rawJson = json_encode([
            'daily' => [
                'time' => ['2026-01-01'],
                'temperature_2m_max' => [10],
                'temperature_2m_min' => [-10],
                'wind_speed_10m_max' => [12],
                'wind_gusts_10m_max' => [20],
                'wind_direction_10m_dominant' => [180],
            ],
        ]);
        $expectedWeathers = [
            new Weather(new DateTime('2026-01-01 00:00:00'), 10, -10, 12, 20, 180),
        ];

        $cacheItem = $this->createMock(CacheItemInterface::class);
        $cacheItem->expects($this->once())
            ->method('isHit')
            ->willReturn(false)
        ;
        $cacheItem->expects($this->once())
            ->method('expiresAfter')
            ->with($this->isInstanceOf(DateInterval::class))
            ->willReturnSelf()
        ;
        $cacheItem->expects($this->once())
            ->method('set')
            ->with($expectedWeathers)
            ->willReturnSelf()
        ;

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

        $this->cache->expects($this->once())
            ->method('getItem')
            ->with('weather.55_755826.37_6173.5.1')
            ->willReturn($cacheItem)
        ;
        $this->cache->expects($this->once())
            ->method('save')
            ->with($cacheItem)
        ;
        $this->client->expects($this->once())
            ->method('request')
            ->with(
                'GET',
                'https://api.open-meteo.com/v1/forecast',
                [
                    'query' => [
                        'latitude' => 55.755826,
                        'longitude' => 37.6173,
                        'forecast_days' => 5,
                        'daily' => 'temperature_2m_max,temperature_2m_min,wind_speed_10m_max,wind_gusts_10m_max,wind_direction_10m_dominant',
                        'timezone' => 'auto',
                    ],
                ]
            )
            ->willReturn($response)
        ;

        $this->assertEquals($expectedWeathers, $this->weatherService->getWeather(55.755826, 37.6173, 5, true));
    }
}
