<?php

namespace App\Model;

use DateTime;

readonly class Weather
{
    public function __construct(
        public DateTime $dateTime,
        public float $maxTemp,
        public float $minTemp,
        public ?float $maxWindSpeed = null,
        public ?float $maxWindGust = null,
        public ?float $windDirection = null,
    ) {
    }
}
