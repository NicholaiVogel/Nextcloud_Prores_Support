<?php

declare(strict_types=1);

namespace OCA\NextcloudProresSupport\Service;

use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\IConfig;
use Psr\Log\LoggerInterface;

class HLSManager {
	private IAppData $appData;
	private IConfig $config;
	private LoggerInterface $logger;
	private int $cacheTTL = 2592000; // 30 days in seconds

	public function __construct(IAppData $appData, IConfig $config, LoggerInterface $logger) {
		$this->appData = $appData;
		$this->config = $config;
		$this->logger = $logger;
	}

	/**
	 * Get or create HLS directory for a file ID
	 *
	 * @param string $fileId
	 * @return ISimpleFolder
	 */
	public function getHLSDir(string $fileId): ISimpleFolder {
		try {
			return $this->appData->getFolder($fileId);
		} catch (NotFoundException $e) {
			return $this->appData->newFolder($fileId);
		}
	}

	/**
	 * Check if HLS playlist exists and is fresh (within TTL)
	 *
	 * @param string $fileId
	 * @return bool
	 */
	public function hasHLS(string $fileId): bool {
		try {
			$folder = $this->appData->getFolder($fileId);
			$file = $folder->getFile('playlist.m3u8');
			
			if (time() - $file->getMTime() > $this->cacheTTL) {
				return false;
			}
			return true;
		} catch (NotFoundException $e) {
			return false;
		}
	}

	/**
	 * Get the absolute path to the HLS directory for a file ID
	 *
	 * @param string $fileId
	 * @return string
	 */
	public function getHLSDirPath(string $fileId): string {
		$dataDir = $this->config->getSystemValue('datadirectory', \OC::$SERVERROOT . '/data');
		$instanceId = $this->config->getSystemValue('instanceid', null);
		$appId = 'nextcloudproressupport';
		
		return rtrim($dataDir, '/') . '/appdata_' . $instanceId . '/' . $appId . '/' . $fileId;
	}

	/**
	 * Remove HLS files older than TTL
	 * 
	 * @return void
	 */
	public function cleanupOldHLS(): void {
		$filesDeleted = 0;
		
		try {
			$items = $this->appData->getDirectoryListing();
			foreach ($items as $item) {
				if ($item instanceof ISimpleFolder) {
					$this->cleanupFolder($item, $filesDeleted);
				}
			}
		} catch (NotFoundException $e) {
			// Ignore if root is empty or not found
		}

		if ($filesDeleted > 0) {
			$this->logger->info("Cleaned up $filesDeleted old HLS files", ['app' => 'nextcloudproressupport']);
		}
	}

	/**
	 * Recursive cleanup helper
	 *
	 * @param ISimpleFolder $folder
	 * @param int $filesDeleted
	 */
	private function cleanupFolder(ISimpleFolder $folder, int &$filesDeleted): void {
		$items = $folder->getDirectoryListing();
		$isEmpty = true;

		foreach ($items as $item) {
			if ($item instanceof ISimpleFile) {
				if (time() - $item->getMTime() > $this->cacheTTL) {
					$item->delete();
					$filesDeleted++;
				} else {
					$isEmpty = false;
				}
			} elseif ($item instanceof ISimpleFolder) {
				$this->cleanupFolder($item, $filesDeleted);
				try {
					if (count($item->getDirectoryListing()) === 0) {
						$item->delete();
					} else {
						$isEmpty = false;
					}
				} catch (NotFoundException $e) {
					// Already deleted
				}
			}
		}

		if ($isEmpty) {
			try {
				$folder->delete();
			} catch (NotFoundException $e) {
				// Already deleted
			}
		}
	}
}
