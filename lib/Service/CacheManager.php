<?php

declare(strict_types=1);

namespace OCA\NextcloudProresSupport\Service;

use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\IConfig;
use Psr\Log\LoggerInterface;

class CacheManager {
	public const THUMBNAIL_TTL = 86400;
	public const HLS_TTL = 2592000;
	public const CACHE_SIZE_LIMIT = 10737418240;

	private const METADATA_FILENAME = 'cache_metadata.json';

	private IAppData $appData;
	private IConfig $config;
	private LoggerInterface $logger;
	private ?int $currentCacheSize = null;

	public function __construct(
		IAppData $appData,
		IConfig $config,
		LoggerInterface $logger
	) {
		$this->appData = $appData;
		$this->config = $config;
		$this->logger = $logger;
	}

	public function invalidateOnFileChange(string $fileId): void {
		$this->logger->info("Invalidating cache for file: $fileId");
		$metadata = $this->loadMetadata();
		$updated = false;

		foreach ($metadata as $key => $item) {
			if (($item['fileId'] ?? '') === $fileId) {
				unset($metadata[$key]);
				$updated = true;
			}
		}

		if ($updated) {
			$this->saveMetadata($metadata);
		}

		try {
			$folder = $this->appData->getFolder($fileId);
			$folder->delete();
		} catch (NotFoundException $e) {
		} catch (NotPermittedException $e) {
			$this->logger->error("Failed to delete cache folder for $fileId: " . $e->getMessage());
		}
	}

	public function pruneOldCaches(): void {
		$this->logger->info("Pruning old caches");
		$metadata = $this->loadMetadata();
		$now = time();
		$changed = false;

		foreach ($metadata as $key => $item) {
			$type = $item['type'] ?? 'unknown';
			$created = (int)($item['created'] ?? 0);
			$ttl = 0;

			if ($type === 'thumbnail') {
				$ttl = self::THUMBNAIL_TTL;
			} elseif ($type === 'hls') {
				$ttl = self::HLS_TTL;
			}

			if ($ttl > 0 && ($now - $created) > $ttl) {
				$this->deleteCacheItem($item, $key);
				unset($metadata[$key]);
				$changed = true;
			}
		}

		if ($changed) {
			$this->saveMetadata($metadata);
		}
	}

	public function pruneByLRU(): void {
		if ($this->checkCacheSizeLimit() <= self::CACHE_SIZE_LIMIT) {
			return;
		}

		$this->logger->info("Pruning cache by LRU");
		$metadata = $this->loadMetadata();

		uasort($metadata, static function ($a, $b) {
			return ($a['lastAccess'] ?? 0) <=> ($b['lastAccess'] ?? 0);
		});

		$currentSize = $this->calculateTotalSize($metadata);

		foreach ($metadata as $key => $item) {
			if ($currentSize <= self::CACHE_SIZE_LIMIT) {
				break;
			}

			$size = (int)($item['size'] ?? 0);
			$this->deleteCacheItem($item, $key);
			unset($metadata[$key]);
			$currentSize -= $size;
		}

		$this->saveMetadata($metadata);
		$this->currentCacheSize = $currentSize;
	}

	public function checkCacheSizeLimit(): int {
		if ($this->currentCacheSize === null) {
			$metadata = $this->loadMetadata();
			$this->currentCacheSize = $this->calculateTotalSize($metadata);
		}
		return $this->currentCacheSize;
	}

	public function registerCacheItem(string $fileId, string $type, int $size): void {
		$metadata = $this->loadMetadata();
		$key = $fileId . '_' . $type;
		$now = time();

		$metadata[$key] = [
			'fileId' => $fileId,
			'type' => $type,
			'size' => $size,
			'created' => $metadata[$key]['created'] ?? $now,
			'lastAccess' => $now,
		];

		$this->saveMetadata($metadata);
		$this->currentCacheSize = null;
	}

	public function touch(string $fileId, string $type): void {
		$metadata = $this->loadMetadata();
		$key = $fileId . '_' . $type;

		if (isset($metadata[$key])) {
			$metadata[$key]['lastAccess'] = time();
			$this->saveMetadata($metadata);
		}
	}

	private function loadMetadata(): array {
		try {
			$file = $this->appData->getFile(self::METADATA_FILENAME);
			$content = $file->getContent();
			$data = json_decode($content, true);
			return is_array($data) ? $data : [];
		} catch (NotFoundException $e) {
			return [];
		} catch (\Exception $e) {
			$this->logger->error("Failed to load cache metadata: " . $e->getMessage());
			return [];
		}
	}

	private function saveMetadata(array $data): void {
		try {
			try {
				$file = $this->appData->getFile(self::METADATA_FILENAME);
			} catch (NotFoundException $e) {
				$file = $this->appData->newFile(self::METADATA_FILENAME);
			}
			$file->putContent(json_encode($data));
		} catch (\Exception $e) {
			$this->logger->error("Failed to save cache metadata: " . $e->getMessage());
		}
	}

	private function calculateTotalSize(array $metadata): int {
		$total = 0;
		foreach ($metadata as $item) {
			$total += (int)($item['size'] ?? 0);
		}
		return $total;
	}

	private function deleteCacheItem(array $item, string $key): void {
		$fileId = $item['fileId'] ?? '';
		if ($fileId === '') {
			return;
		}

		try {
			$folder = $this->appData->getFolder($fileId);
			$type = $item['type'] ?? '';

			if ($type === 'thumbnail') {
				try {
					$folder->getFile('thumbnail')->delete();
				} catch (NotFoundException $e) {
				}
			} elseif ($type === 'hls') {
				try {
					$folder->getFolder('hls')->delete();
				} catch (NotFoundException $e) {
				}
			}

			if (empty($folder->getDirectoryListing())) {
				$folder->delete();
			}
		} catch (NotFoundException $e) {
		} catch (\Exception $e) {
			$this->logger->error("Error deleting cache item $key: " . $e->getMessage());
		}
	}
}
