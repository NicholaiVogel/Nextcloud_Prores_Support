<?php

declare(strict_types=1);

/**
 * @copyright Copyright (c) 2026 Nextcloud GmbH
 *
 * @license AGPL-3.0
 *
 * This code is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License, version 3,
 * as published by the Free Software Foundation.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License, version 3,
 * along with this program. If not, see <http://www.gnu.org/licenses/>
 *
 */

namespace OCA\NextcloudProresSupport\Preview;

use OC\Preview\ProviderV2;
use OCP\Files\File;
use OCP\IImage;
use OCP\ILogger;
use OCP\Image;
use OCP\ITempManager;

class EXRPreviewProvider extends ProviderV2 {
	private ILogger $logger;
	private ITempManager $tempManager;
	private array $tmpFiles = [];

	public function __construct(ILogger $logger, ITempManager $tempManager) {
		parent::__construct();
		$this->logger = $logger;
		$this->tempManager = $tempManager;
	}

	public function getMimeType(): string {
		return '/image\/x-exr/';
	}

	public function isAvailable(File $file): bool {
		if ($file->getSize() > 2 * 1024 * 1024 * 1024) {
			$this->logger->debug('EXR file too large for preview: ' . $file->getName(), ['app' => 'nextcloudproressupport']);
			return false;
		}

		$output = [];
		$returnVar = 0;
		exec('which ffmpeg', $output, $returnVar);
		if ($returnVar !== 0) {
			$this->logger->debug('FFmpeg not found', ['app' => 'nextcloudproressupport']);
			return false;
		}

		return true;
	}

	public function getThumbnail(File $file, int $maxX, int $maxY): ?IImage {
		$this->logger->info('Processing EXR file: ' . $file->getName(), ['app' => 'nextcloudproressupport']);

		$localPath = $file->getSystemPath();
		
		if ($localPath === null) {
			$localPath = $this->tempManager->getTemporaryFile('.exr');
			file_put_contents($localPath, $file->getContent());
			$this->tmpFiles[] = $localPath;
		}

		$outputFile = $this->tempManager->getTemporaryFile('.jpg');
		$this->tmpFiles[] = $outputFile;

		// FFmpeg filters:
		// 1. zscale: linear -> bt709
		// 2. tonemap: hable (HDR -> SDR)
		// 3. zscale: bt709/tv range
		// 4. scale: resize
		
		$filters = [
			'zscale=transferin=linear:transfer=bt709:primariesin=bt709:primaries=bt709',
			'tonemap=hable:desat=2:peak=100',
			'zscale=t=bt709:m=bt709:r=tv',
			sprintf('scale=w=%d:h=%d:force_original_aspect_ratio=decrease', $maxX, $maxY),
		];
		
		$filterString = implode(',', $filters);

		// Command: nice -n 15 ffmpeg -y -i <input> -vf <filters> -pix_fmt yuv420p -q:v 2 <output>
		// Note: -pix_fmt yuv420p used to ensure sRGB compatible output for JPEG
		$cmd = sprintf(
			'nice -n 15 ffmpeg -y -i %s -vf %s -pix_fmt yuv420p -q:v 2 %s',
			escapeshellarg($localPath),
			escapeshellarg($filterString),
			escapeshellarg($outputFile)
		);

		$this->logger->debug('Executing FFmpeg command: ' . $cmd, ['app' => 'nextcloudproressupport']);

		$output = [];
		$returnVar = 0;
		exec($cmd . ' 2>&1', $output, $returnVar);

		if ($returnVar !== 0) {
			$this->logger->error('FFmpeg conversion failed: ' . implode("\n", $output), ['app' => 'nextcloudproressupport']);
			$this->cleanTmpFiles();
			return null;
		}

		if (!file_exists($outputFile) || filesize($outputFile) === 0) {
			$this->logger->error('FFmpeg produced empty or missing file', ['app' => 'nextcloudproressupport']);
			$this->cleanTmpFiles();
			return null;
		}

		$image = new Image();
		$image->loadFromFile($outputFile);
		
		$this->cleanTmpFiles();

		if ($image->valid()) {
			return $image;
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
}
