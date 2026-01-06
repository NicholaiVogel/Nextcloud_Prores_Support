<?php

declare(strict_types=1);

namespace OCA\NextcloudProresSupport\Controller;

use OCA\NextcloudProresSupport\Service\FFmpegService;
use OCA\NextcloudProresSupport\Service\HLSManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\StreamResponse;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IRequest;
use OCP\IURLGenerator;

class TranscodeController extends Controller {
    private FFmpegService $ffmpegService;
    private HLSManager $hlsManager;
    private IRootFolder $rootFolder;
    private IURLGenerator $urlGenerator;

    public function __construct(
        string $AppName,
        IRequest $request,
        FFmpegService $ffmpegService,
        HLSManager $hlsManager,
        IRootFolder $rootFolder,
        IURLGenerator $urlGenerator
    ) {
        parent::__construct($AppName, $request);
        $this->ffmpegService = $ffmpegService;
        $this->hlsManager = $hlsManager;
        $this->rootFolder = $rootFolder;
        $this->urlGenerator = $urlGenerator;
    }

    /**
     * Get the HLS playlist for a video file
     * 
     * @param string $fileId
     * @return DataResponse
     */
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'GET', url: '/api/hls/{fileId}/playlist')]
	public function getHLSPlaylist(string $fileId): DataResponse {
		$hlsPath = $this->hlsManager->getHLSDirPath($fileId);

		if (!$this->hlsManager->hasHLS($fileId)) {
			try {
				$nodes = $this->rootFolder->getById($fileId);
				if (empty($nodes)) {
					return new DataResponse(['message' => 'File not found'], Http::STATUS_NOT_FOUND);
				}
				$file = $nodes[0];

				$inputPath = $file->getStorage()->getLocalFile($file->getInternalPath());

				$result = $this->ffmpegService->transcodeToHLS($inputPath, $hlsPath);

				if ($result['status'] === 'error') {
					return new DataResponse(['message' => $result['message']], Http::STATUS_INTERNAL_SERVER_ERROR);
				}
			} catch (NotFoundException $e) {
				return new DataResponse(['message' => 'File not found'], Http::STATUS_NOT_FOUND);
			} catch (\Exception $e) {
				return new DataResponse(['message' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
			}
		}

		$url = $this->urlGenerator->linkToRouteAbsolute('nextcloudproressupport.transcode.serveHLSFile', [
			'fileId' => $fileId,
			'path' => 'master.m3u8'
		]);

		return new DataResponse(['playlistUrl' => $url]);
	}

	/**
	 * Serve HLS segment or playlist file
	 * 
	 * @param string $fileId
	 * @param string $path
	 * @return Http\Response
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/hls/{fileId}/{path}')]
	public function serveHLSFile(string $fileId, string $path): Http\Response {
		// Sanitize path to prevent directory traversal
		if (basename($path) !== $path) {
			return new DataResponse(['message' => 'Invalid path'], Http::STATUS_BAD_REQUEST);
		}

		$fullPath = $this->hlsManager->getHLSDirPath($fileId) . '/' . $path;

		if (!file_exists($fullPath)) {
			return new DataResponse(['message' => 'File not found'], Http::STATUS_NOT_FOUND);
		}

		$fp = fopen($fullPath, 'rb');
		$response = new StreamResponse($fp);

		$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
		if ($ext === 'm3u8') {
			$response->addHeader('Content-Type', 'application/vnd.apple.mpegurl');
		} elseif ($ext === 'ts') {
			$response->addHeader('Content-Type', 'video/MP2T');
		}

		return $response;
	}

}
