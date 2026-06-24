<?php

namespace App\Tests\Functional\Controller;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class WeatherControllerTest extends WebTestCase
{
    public function testGetWeatherForVladovostok(): void
    {
        $client = static::createClient();
        $this->configureWeatherApi($this->createRawJson(false));
        $client->request('GET', '/weather/vladivostok');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.forecast-title', 'Vladivostok');
        $this->assertAnySelectorTextContains('.weather-item', 'max temperature: 10');
    }

    public function testGetWeatherFormMoscow(): void
    {
        $client = static::createClient();
        $this->configureWeatherApi($this->createRawJson(true));
        $client->request('GET', '/weather/moscow');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.forecast-title', 'Moscow');
        $this->assertAnySelectorTextContains('.weather-item', 'wind speed: 12');
    }

    public function testClearWeatherCache(): void
    {
        $client = static::createClient();
        $cache = static::getContainer()->get('weather.cache');
        $this->assertInstanceOf(CacheItemPoolInterface::class, $cache);

        $item = $cache->getItem('weather.test');
        $item->set(['forecast']);
        $cache->save($item);
        $this->assertTrue($cache->hasItem('weather.test'));

        $client->request('GET', '/weather/clear');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Weather cache cleared', $client->getResponse()->getContent());
        $this->assertFalse($cache->hasItem('weather.test'));
    }

    private function configureWeatherApi(string $json): void
    {
        static::getContainer()->set(
            HttpClientInterface::class,
            new MockHttpClient(new MockResponse($json, ['http_code' => 200])),
        );

        static::getContainer()->get('weather.cache')->clear();
    }

    private function createRawJson(bool $withWind): string
    {
        $daily = [
            'time' => ['2026-01-01'],
            'temperature_2m_max' => [10],
            'temperature_2m_min' => [-10],
        ];

        if ($withWind) {
            $daily['wind_speed_10m_max'] = [12];
            $daily['wind_gusts_10m_max'] = [20];
            $daily['wind_direction_10m_dominant'] = [180];
        }

        return json_encode(['daily' => $daily], JSON_THROW_ON_ERROR);
    }
}
