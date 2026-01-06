<?php

declare(strict_types=1);

/**
 * @copyright 2026 Nicholai Vogel <nicholai@nicholai.work>
 *
 * @author Nicholai Vogel <nicholai@nicholai.work>
 *
 * @license AGPL-3.0-or-later
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as
 * published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 *
 */

namespace OCA\NextcloudProresSupport\Preview;

use OC\Preview\ProviderV2;
use OCP\Files\File;
use OCP\Files\FileInfo;
use OCP\IImage;
use OCP\Image;
use Psr\Log\LoggerInterface;
use OCP\ITempManager;

class ProResPreviewProvider extends ProviderV2 {
	private LoggerInterface $logger;
	private ITempManager $tempManager;
	private array $tmpFiles = [];

	public function __construct(LoggerInterface $logger, ITempManager $tempManager) {
		parent::__construct();
		$this->logger = $logger;
		$this->tempManager = $tempManager;
	}

	/**
	 * {@inheritDoc}
	 */
	public function getMimeType(): string {
		return '/video\/quicktime/';
	}

	/**
	 * {@inheritDoc}
	 */
	public function isAvailable(FileInfo $file): bool {
		if ($file->getSize() > 500 * 1024 * 1024) {
			return false;
		}

		$returnVar = 0;
		exec('which ffmpeg', $output, $returnVar);
		return $returnVar === 0;
	}

	/**
	 * {@inheritDoc}
	 */
	public function getThumbnail(File $file, int $maxX, int $maxY): ?IImage {
		$localFile = $this->getLocalFile($file);

		if ($localFile === false) {
			return null;
		}

		try {
			$duration = $this->getVideoDuration($localFile);
			$timestamps = $this->getTimestamps($duration);

			$tmpPath = $this->tempManager->getTemporaryFile('.jpg');
			$this->tmpFiles[] = $tmpPath;

			foreach ($timestamps as $time) {
				if ($this->generateThumbnailAt($localFile, $time, $maxX, $maxY, $tmpPath)) {
					$image = new Image();
					$image->loadFromFile($tmpPath);

					if ($image->valid()) {
						$this->logger->info('ProRes thumbnail generated successfully', [
							'file' => $file->getPath(),
							'timestamp' => $time
						]);
						// Temp file is cleaned up in finally block via cleanTmpFiles
						return $image;
					}
				}
			}

			$this->logger->warning('Failed to generate ProRes thumbnail at any timestamp', [
				'file' => $file->getPath()
			]);

		} catch (\Exception $e) {
			$this->logger->error('Error generating ProRes thumbnail: ' . $e->getMessage(), [
				'exception' => $e,
				'file' => $file->getPath()
			]);
		} finally {
			$this->cleanTmpFiles();
		}

		return null;
	}

	private function cleanTmpFiles(): void {
		foreach ($this->tmpFiles as $file) {
			if (file_exists($file)) {
				unlink($file);
			}
		}
		$this->tmpFiles = [];
	}

	private function getVideoDuration(string $path): float {
		$cmd = sprintf(
			'ffprobe -v error -show_entries format=duration -of default=noprint_wrappers=1:nokey=1 %s',
			escapeshellarg($path)
		);

		exec($cmd, $output, $returnVar);

		if ($returnVar === 0 && isset($output[0]) && is_numeric($output[0])) {
			return (float)$output[0];
		}

		return 0.0;
	}

	private function getTimestamps(float $duration): array {
		$timestamps = [];

		$smartTime = $duration * 0.1;
		if ($smartTime < 1) {
			$smartTime = 1;
		} elseif ($smartTime > 5) {
			$smartTime = 5;
		}

		if ($duration > 0 && $smartTime > $duration) {
			$smartTime = $duration / 2;
		}

		$timestamps[] = $smartTime;
		$timestamps[] = 5;
		$timestamps[] = 1;
		$timestamps[] = 0;

		return array_values(array_unique($timestamps));
	}

	private function generateThumbnailAt(string $inputPath, float $time, int $maxX, int $maxY, string $outputPath): bool {
		$cmd = sprintf(
			'nice -n 15 ffmpeg -hwaccel auto -y -ss %s -i %s -vf %s -vframes 1 -q:v 2 -c:v mjpeg %s 2>&1',
			escapeshellarg((string)$time),
			escapeshellarg($inputPath),
			escapeshellarg("scale={$maxX}:{$maxY}:force_original_aspect_ratio=decrease"),
			escapeshellarg($outputPath)
		);

		exec($cmd, $output, $returnVar);

		if ($returnVar !== 0) {
			$this->logger->debug('FFmpeg thumbnail generation failed', [
				'cmd' => $cmd,
				'output' => $output
			]);
			return false;
		}

		return file_exists($outputPath) && filesize($outputPath) > 0;
	}
}
