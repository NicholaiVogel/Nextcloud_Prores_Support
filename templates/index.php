<?php

declare(strict_types=1);

use OCP\Util;

Util::addScript(OCA\NextcloudProresSupport\AppInfo\Application::APP_ID, OCA\NextcloudProresSupport\AppInfo\Application::APP_ID . '-main');
Util::addStyle(OCA\NextcloudProresSupport\AppInfo\Application::APP_ID, OCA\NextcloudProresSupport\AppInfo\Application::APP_ID . '-main');

?>

<div id="nextcloudproressupport"></div>
