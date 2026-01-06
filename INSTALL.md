# Installation Guide: Nextcloud ProRes and EXR Support

This guide provides step-by-step instructions for installing and configuring the Nextcloud ProRes and EXR Support app.

## Prerequisites

Before installing, ensure your environment meets the following requirements:

1.  **Nextcloud Instance**: Version 29, 30, 31, or 32 installed and running.
2.  **Access**: Shell (SSH) access to your Nextcloud server.
3.  **FFmpeg**:
    - **Version**: FFmpeg 8.0 or newer is recommended.
    - **Codecs**: Must include `prores` decoder and `h264` encoder.
    - **Hardware Support**: `h264_nvenc` (NVIDIA), `h264_qsv` (Intel), or `h264_vaapi` (AMD/Intel) if using hardware acceleration.
4.  **Node.js & NPM**: Required to build the frontend assets.

## Step-by-Step Installation

### 1. Download/Copy the App
Place the `nextcloudproressupport` directory into your Nextcloud `apps/` directory.

```bash
# Example
cd /var/www/nextcloud/apps
# git clone ... or cp -r ...
```

### 2. Enable the App
Run the Nextcloud `occ` command to enable the app.

```bash
cd /var/www/nextcloud
sudo -u www-data php occ app:enable nextcloudproressupport
```
*(Replace `www-data` with your web server user if different).*

### 3. Register MIME Types
This step is critical. Nextcloud does not recognize `.mov` (ProRes) or `.exr` files by default in a way that allows custom providers to handle them easily without this update.

```bash
# Update the JS mimetype aliases
sudo -u www-data php occ maintenance:mimetype:update-js

# Update the database and repair file cache to apply changes to existing files
sudo -u www-data php occ maintenance:mimetype:update-db --repair-filecache
```
*Note: The `--repair-filecache` step can take a long time depending on the number of files in your instance.*

### 4. Build Frontend Assets
The app requires built JavaScript assets for the viewers.

```bash
cd /var/www/nextcloud/apps/nextcloudproressupport
npm install
npm run build
```

### 5. Verify Installation
Log in to Nextcloud as an admin. Go to **Settings > Administration > Logging** to ensure no immediate errors occurred.

## Configuration

Add configuration parameters to your `/var/www/nextcloud/config/config.php` file to tune performance.

### Hardware Acceleration (`hw_accel`)
Determines how FFmpeg transcodes video for HLS streaming.

- **`auto`** (Default): Tries to detect available hardware. Falls back to CPU.
- **`nvenc`**: NVIDIA NVENC (Requires NVIDIA GPU and drivers).
- **`qsv`**: Intel QuickSync Video (Requires compatible Intel CPU).
- **`vaapi`**: Video Acceleration API (Generic, works with AMD/Intel).
- **`none`**: Forces CPU transcoding (High CPU usage, robust compatibility).

```php
// config.php example
'nextcloudproressupport.hw_accel' => 'nvenc',
```

### HLS Cache (`hls_cache_ttl`)
Defines how long (in seconds) generated HLS segments remain in the cache.

- Default: `3600` (1 hour)
- Recommended for busy servers: `7200` or higher.

```php
'nextcloudproressupport.hls_cache_ttl' => 3600,
```

### File Size Limits
Prevent processing of extremely large files that might crash the server.

- **`max_video_size`**: Bytes. 0 for unlimited.
- **`max_exr_size`**: Bytes. 0 for unlimited.

```php
'nextcloudproressupport.max_video_size' => 10737418240, // 10 GB
```

## Testing

1.  **ProRes**: Upload a `test.mov` (ProRes 422).
    -   Check if a thumbnail appears after a few moments.
    -   Click the file. The viewer should open, and the video should play.
    -   On the server, check `top` or `nvidia-smi` to see if `ffmpeg` is running and using resources.

2.  **EXR**: Upload a `test.exr`.
    -   Check for a thumbnail.
    -   Click the file. The WebGL viewer should load.
    -   Adjust the "Exposure" slider; the image brightness should change immediately.

## Troubleshooting

### "MIME type not supported" or "File downloads instead of playing"
**Cause**: Nextcloud doesn't know the app handles this file type.
**Fix**: Re-run the MIME type update commands (Step 3). Ensure you clear your browser cache.

### Thumbnails not generating
**Cause**: `ffmpeg` binary not found or PHP `shell_exec` disabled.
**Fix**:
-   Verify FFmpeg path: `which ffmpeg`
-   Check PHP `php.ini` to ensure `shell_exec` is not in `disable_functions`.
-   Check Nextcloud log: `tail -f /var/www/nextcloud/data/nextcloud.log`

### HLS Stream Fails / Buffers Indefinitely
**Cause**: Transcoding failed.
**Fix**:
-   Check logs. If using `nvenc`, ensure the `www-data` user has access to the GPU (sometimes requires adding user to `video` group).
-   Try setting `'nextcloudproressupport.hw_accel' => 'none'` to rule out hardware issues.

### "Module not found" in Browser Console
**Cause**: Frontend assets not built.
**Fix**: Run `npm run build` in the app directory.
