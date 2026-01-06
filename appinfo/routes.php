<?php

return [
	'routes' => [
		[
			'name' => 'transcode#getHLSPlaylist',
			'url' => '/api/hls/{fileId}/playlist',
			'verb' => 'GET',
		],
		[
			'name' => 'transcode#serveHLSFile',
			'url' => '/api/hls/{fileId}/{path}',
			'verb' => 'GET',
		],
	],
];
