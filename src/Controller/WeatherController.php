<?php

namespace App\Controller;

use App\Service\WeatherService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class WeatherController extends AbstractController
{
    private const VLADIVOSTOK_LAT = 43.128292;
    private const VLADIVOSTOK_LON = 131.98212;
    private const MOSCOW_LAT = 55.755826;
    private const MOSCOW_LON = 37.6173;

    public function __construct(private WeatherService $weatherService)
    {
    }

    #[Route('/weather/vladivostok', name: 'app_weather_vladivostok')]
    public function vladovostokWeather(): Response
    {
        return $this->render('weather/index.html.twig', [
            'city' => 'Vladivostok',
            'weathers' => $this->weatherService->getWeather(self::VLADIVOSTOK_LAT, self::VLADIVOSTOK_LON),
        ]);
    }

    #[Route('/weather/moscow', name: 'app_weather_moscow')]
    public function moscowWeather(): Response
    {
        return $this->render('weather/index.html.twig', [
            'city' => 'Moscow',
            'weathers' => $this->weatherService->getWeather(self::MOSCOW_LAT, self::MOSCOW_LON, 5, true),
        ]);
    }

    #[Route('/weather/clear', name: 'app_weather_clear')]
    public function clearWeatherCache(): Response
    {
        $this->weatherService->clearCache();

        return new Response('Weather cache cleared');
    }
}
