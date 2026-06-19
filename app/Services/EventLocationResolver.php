<?php

namespace App\Services;

class EventLocationResolver
{
    private const FILTER_RADIUS = 0.75;

    /**
     * Seed anchors used to turn coordinates into approximate local places.
     *
     * @var array<int, array{slug: string, label: string, lat: float, lng: float, timezone: string}>
     */
    private const LOCATIONS = [
        ['slug' => 'new-york-us', 'label' => 'New York, USA', 'lat' => 40.7128, 'lng' => -74.0060, 'timezone' => 'America/New_York'],
        ['slug' => 'los-angeles-us', 'label' => 'Los Angeles, USA', 'lat' => 34.0522, 'lng' => -118.2437, 'timezone' => 'America/Los_Angeles'],
        ['slug' => 'chicago-us', 'label' => 'Chicago, USA', 'lat' => 41.8781, 'lng' => -87.6298, 'timezone' => 'America/Chicago'],
        ['slug' => 'austin-us', 'label' => 'Austin, USA', 'lat' => 30.2672, 'lng' => -97.7431, 'timezone' => 'America/Chicago'],
        ['slug' => 'san-francisco-us', 'label' => 'San Francisco, USA', 'lat' => 37.7749, 'lng' => -122.4194, 'timezone' => 'America/Los_Angeles'],
        ['slug' => 'seattle-us', 'label' => 'Seattle, USA', 'lat' => 47.6062, 'lng' => -122.3321, 'timezone' => 'America/Los_Angeles'],
        ['slug' => 'miami-us', 'label' => 'Miami, USA', 'lat' => 25.7617, 'lng' => -80.1918, 'timezone' => 'America/New_York'],
        ['slug' => 'toronto-ca', 'label' => 'Toronto, Canada', 'lat' => 43.6532, 'lng' => -79.3832, 'timezone' => 'America/Toronto'],
        ['slug' => 'vancouver-ca', 'label' => 'Vancouver, Canada', 'lat' => 49.2827, 'lng' => -123.1207, 'timezone' => 'America/Vancouver'],
        ['slug' => 'mexico-city-mx', 'label' => 'Mexico City, Mexico', 'lat' => 19.4326, 'lng' => -99.1332, 'timezone' => 'America/Mexico_City'],
        ['slug' => 'london-gb', 'label' => 'London, UK', 'lat' => 51.5074, 'lng' => -0.1278, 'timezone' => 'Europe/London'],
        ['slug' => 'paris-fr', 'label' => 'Paris, France', 'lat' => 48.8566, 'lng' => 2.3522, 'timezone' => 'Europe/Paris'],
        ['slug' => 'berlin-de', 'label' => 'Berlin, Germany', 'lat' => 52.5200, 'lng' => 13.4050, 'timezone' => 'Europe/Berlin'],
        ['slug' => 'madrid-es', 'label' => 'Madrid, Spain', 'lat' => 40.4168, 'lng' => -3.7038, 'timezone' => 'Europe/Madrid'],
        ['slug' => 'rome-it', 'label' => 'Rome, Italy', 'lat' => 41.9028, 'lng' => 12.4964, 'timezone' => 'Europe/Rome'],
        ['slug' => 'amsterdam-nl', 'label' => 'Amsterdam, Netherlands', 'lat' => 52.3676, 'lng' => 4.9041, 'timezone' => 'Europe/Amsterdam'],
        ['slug' => 'tokyo-jp', 'label' => 'Tokyo, Japan', 'lat' => 35.6762, 'lng' => 139.6503, 'timezone' => 'Asia/Tokyo'],
        ['slug' => 'seoul-kr', 'label' => 'Seoul, South Korea', 'lat' => 37.5665, 'lng' => 126.9780, 'timezone' => 'Asia/Seoul'],
        ['slug' => 'singapore-sg', 'label' => 'Singapore', 'lat' => 1.3521, 'lng' => 103.8198, 'timezone' => 'Asia/Singapore'],
        ['slug' => 'sydney-au', 'label' => 'Sydney, Australia', 'lat' => -33.8688, 'lng' => 151.2093, 'timezone' => 'Australia/Sydney'],
        ['slug' => 'dubai-ae', 'label' => 'Dubai, UAE', 'lat' => 25.2048, 'lng' => 55.2708, 'timezone' => 'Asia/Dubai'],
        ['slug' => 'sao-paulo-br', 'label' => 'Sao Paulo, Brazil', 'lat' => -23.5505, 'lng' => -46.6333, 'timezone' => 'America/Sao_Paulo'],
    ];

    /**
     * @return array<int, array{slug: string, label: string}>
     */
    public function options(): array
    {
        return array_map(
            fn (array $location): array => [
                'slug' => $location['slug'],
                'label' => $location['label'],
            ],
            self::LOCATIONS,
        );
    }

    /**
     * @return array{label: string, slug: string|null, timezone: string, coordinates: array{latitude: float|null, longitude: float|null}}
     */
    public function resolve(?float $latitude, ?float $longitude): array
    {
        if ($latitude === null || $longitude === null) {
            return [
                'label' => 'Location TBA',
                'slug' => null,
                'timezone' => 'UTC',
                'coordinates' => [
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                ],
            ];
        }

        $nearest = self::LOCATIONS[0];
        $bestDistance = PHP_FLOAT_MAX;

        foreach (self::LOCATIONS as $location) {
            $distance = $this->distanceScore($latitude, $longitude, $location['lat'], $location['lng']);

            if ($distance < $bestDistance) {
                $nearest = $location;
                $bestDistance = $distance;
            }
        }

        return [
            'label' => $nearest['label'],
            'slug' => $nearest['slug'],
            'timezone' => $nearest['timezone'],
            'coordinates' => [
                'latitude' => $latitude,
                'longitude' => $longitude,
            ],
        ];
    }

    /**
     * @return array{lat_min: float, lat_max: float, lng_min: float, lng_max: float}|null
     */
    public function boundsForSlug(?string $slug): ?array
    {
        if (! $slug) {
            return null;
        }

        foreach (self::LOCATIONS as $location) {
            if ($location['slug'] !== $slug) {
                continue;
            }

            return [
                'lat_min' => $location['lat'] - self::FILTER_RADIUS,
                'lat_max' => $location['lat'] + self::FILTER_RADIUS,
                'lng_min' => $location['lng'] - self::FILTER_RADIUS,
                'lng_max' => $location['lng'] + self::FILTER_RADIUS,
            ];
        }

        return null;
    }

    private function distanceScore(float $latitude, float $longitude, float $targetLatitude, float $targetLongitude): float
    {
        $latDistance = $latitude - $targetLatitude;
        $lngDistance = ($longitude - $targetLongitude) * cos(deg2rad($targetLatitude));

        return ($latDistance * $latDistance) + ($lngDistance * $lngDistance);
    }
}
