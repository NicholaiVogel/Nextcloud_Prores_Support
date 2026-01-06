<?php

declare(strict_types=1);

namespace OCA\NextcloudProresSupport\AppInfo;

use OCA\NextcloudProresSupport\Preview\EXRPreviewProvider;
use OCA\NextcloudProresSupport\Preview\ProResPreviewProvider;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

class Application extends App implements IBootstrap {
	public const APP_ID = 'nextcloudproressupport';

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct() {
		parent::__construct(self::APP_ID);
	}

	public function register(IRegistrationContext $context): void {
		$context->registerPreviewProvider('/video\/quicktime/', ProResPreviewProvider::class);
		$context->registerPreviewProvider('/image\/x-exr/', EXRPreviewProvider::class);
	}

	public function boot(IBootContext $context): void {
	}
}
