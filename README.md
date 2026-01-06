# Nextcloud ProRes and EXR Support

This Nextcloud app adds professional media support to your Nextcloud instance, enabling thumbnail generation, streaming, and viewing for Apple ProRes (`.mov`) video files and OpenEXR (`.exr`) image sequences/files.

It leverages FFmpeg for backend processing (including hardware acceleration) and uses modern web technologies (HLS.js, Three.js) for high-performance frontend rendering.

## Features

- **Apple ProRes Support**:
  - Automatic thumbnail generation for ProRes 422/4444 files.
  - Adaptive HLS streaming for smooth playback in the browser.
  - Hardware-accelerated transcoding (NVENC, QSV, VAAPI).

- **OpenEXR Support**:
  - Thumbnail generation for high-dynamic-range EXR images.
  - WebGL-based viewer with real-time exposure and gamma tone mapping.
  - Supports multi-channel and high-bitrate EXR files.

- **Performance**:
  - Efficient HLS caching mechanism.
  - Configurable hardware acceleration strategies.
  - Offloaded processing to FFmpeg.

## Requirements

- **Nextcloud**: Version 29, 30, 31, or 32.
- **FFmpeg**: Version 8.0 or higher is recommended for best HLS and EXR support.
- **Hardware**: A dedicated GPU (NVIDIA, Intel, or AMD) is highly recommended for transcoding performance, but CPU fallback is available.
- **Operating System**: Linux (tested on Ubuntu/Debian).

## Installation

For detailed installation instructions, please refer to [INSTALL.md](INSTALL.md).

**Quick Summary:**
1. Copy the app to your Nextcloud `apps/` directory.
2. Enable the app via OCC: `php occ app:enable nextcloudproressupport`
3. Register new MIME types: `php occ maintenance:mimetype:update-js`
4. Repair file cache: `php occ maintenance:mimetype:update-db --repair-filecache`
5. Build frontend assets: `npm install && npm run build`

## Configuration

Add the following configuration options to your Nextcloud `config/config.php` file to customize the app's behavior.

| Option | Description | Default | Values |
| :--- | :--- | :--- | :--- |
| `nextcloudproressupport.hw_accel` | Hardware acceleration strategy | `auto` | `nvenc`, `qsv`, `vaapi`, `none`, `auto` |
| `nextcloudproressupport.hls_cache_ttl` | Time-to-live for HLS segments (seconds) | `3600` | Integer |
| `nextcloudproressupport.max_video_size` | Max video size for processing (bytes) | `0` (unlimited) | Integer |
| `nextcloudproressupport.max_exr_size` | Max EXR size for processing (bytes) | `0` (unlimited) | Integer |

**Example `config.php` snippet:**

```php
'nextcloudproressupport.hw_accel' => 'nvenc',
'nextcloudproressupport.hls_cache_ttl' => 7200,
```

## Usage

### ProRes Streaming
1. Upload a `.mov` file encoded in Apple ProRes.
2. The app will automatically generate a preview thumbnail.
3. Click the file to open the viewer. The video will start streaming using HLS (HTTP Live Streaming).
   - *Note: The first playback might take a few seconds to start while the transcoder initializes.*

### EXR Viewing
1. Upload an `.exr` file.
2. A thumbnail will be generated.
3. Click the file to open the interactive viewer.
4. Use the on-screen controls to adjust **Exposure** and **Gamma** in real-time.

## Troubleshooting

- **No thumbnails?** Check your FFmpeg installation and ensure `shell_exec` is allowed in PHP. Check `nextcloud.log` for errors.
- **Video buffering?** Ensure your hardware acceleration is correctly configured. `nvenc` requires NVIDIA drivers; `qsv` requires Intel Media SDK.
- **"MIME type not supported"?** You must run the `maintenance:mimetype:update-db` command after installation.

For more issues and solutions, see [INSTALL.md](INSTALL.md).
