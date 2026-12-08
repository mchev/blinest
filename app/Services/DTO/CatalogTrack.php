<?php

namespace App\Services\DTO;

final readonly class CatalogTrack
{
    public function __construct(
        public string $provider,
        public string $providerId,
        public string $providerUrl,
        public string $artistName,
        public string $trackName,
        public ?string $albumName,
        public ?string $artworkUrl,
        public int $popularity,
        public ?int $releaseYear,
        public bool $playable,
        public ?string $previewUrl = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'provider' => $this->provider,
            'provider_id' => $this->providerId,
            'provider_url' => $this->providerUrl,
            'artist_name' => $this->artistName,
            'track_name' => $this->trackName,
            'album_name' => $this->albumName,
            'artwork_url' => $this->artworkUrl,
            'popularity' => $this->popularity,
            'release_year' => $this->releaseYear,
        ];
    }
}
