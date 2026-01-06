<?php

declare(strict_types=1);

namespace OCA\NextcloudProresSupport\Service;

use OCP\IConfig;
use Psr\Log\LoggerInterface;

class FFmpegService
{
    private IConfig $config;
    private LoggerInterface $logger;
    private string $ffmpegBinary = '/usr/bin/ffmpeg';

    public function __construct(IConfig $config, LoggerInterface $logger)
    {
        $this->config = $config;
        $this->logger = $logger;
    }

    /**
     * Transcodes an input video file to multi-bitrate HLS using FFmpeg.
     *
     * @param string $inputFile Absolute path to the input video file
     * @param string $outputDir Absolute path to the output directory
     * @param array $options Optional parameters
     * @return array Result array with keys 'status', 'outputDir', and optional 'message'
     */
    public function transcodeToHLS(string $inputFile, string $outputDir, array $options = []): array
    {
        if (!file_exists($inputFile)) {
            $this->logger->error("FFmpegService: Input file not found: " . $inputFile);
            return [
                'status' => 'error',
                'message' => 'Input file not found',
                'outputDir' => $outputDir
            ];
        }

        if (!is_dir($outputDir)) {
            if (!mkdir($outputDir, 0755, true)) {
                $this->logger->error("FFmpegService: Could not create output directory: " . $outputDir);
                return [
                    'status' => 'error',
                    'message' => 'Could not create output directory',
                    'outputDir' => $outputDir
                ];
            }
        }

        $hwAccel = $this->detectHardwareAcceleration();
        $this->logger->info("FFmpegService: Detected Hardware Acceleration: " . $hwAccel);

        $cmd = $this->buildHLSCommand($inputFile, $outputDir, $hwAccel);
        $this->logger->info("FFmpegService: Executing command: " . $cmd);

        $output = [];
        $returnCode = 0;
        exec($cmd . ' 2>&1', $output, $returnCode);

        if ($returnCode !== 0) {
            $errorOutput = implode("\n", $output);
            $this->logger->error("FFmpegService: Transcoding failed. Return code: $returnCode. Output: " . $errorOutput);
            return [
                'status' => 'error',
                'message' => 'Transcoding process failed',
                'outputDir' => $outputDir,
                'details' => $output
            ];
        }

        $this->logger->info("FFmpegService: Transcoding completed successfully.");

        return [
            'status' => 'success',
            'outputDir' => $outputDir
        ];
    }

    /**
     * Detects available hardware acceleration methods.
     * Checks for NVENC, QSV, VAAPI support in the FFmpeg binary.
     *
     * @return string 'nvenc', 'qsv', 'vaapi', or 'none'
     */
    private function detectHardwareAcceleration(): string
    {
        $output = [];
        exec(escapeshellcmd($this->ffmpegBinary) . ' -hide_banner -encoders 2>&1', $output);
        $outputStr = implode("\n", $output);

        if (strpos($outputStr, 'h264_nvenc') !== false) {
            return 'nvenc';
        }
        if (strpos($outputStr, 'h264_qsv') !== false) {
            return 'qsv';
        }
        if (strpos($outputStr, 'h264_vaapi') !== false) {
            return 'vaapi';
        }

        return 'none';
    }

    /**
     * Builds the FFmpeg command for HLS transcoding.
     *
     * @param string $inputFile
     * @param string $outputDir
     * @param string $hwAccel
     * @return string
     */
    private function buildHLSCommand(string $inputFile, string $outputDir, string $hwAccel): string
    {
        $prefix = "nice -n 5 ionice -c 2";
        $ffmpeg = escapeshellcmd($this->ffmpegBinary);
        
        $globalOpts = "-y -hide_banner -loglevel error";
        
        $hwInputOpts = "";
        $filterComplex = "";
        $encoder = "";
        $encodeOpts = "";

        switch ($hwAccel) {
            case 'nvenc':
                $hwInputOpts = "-hwaccel cuda -hwaccel_output_format cuda";
                $encoder = "h264_nvenc";
                $encodeOpts = "-preset p3";
                
                $filterComplex = "\"[0:v]split=3[v1][v2][v3];" .
                                 "[v1]scale_cuda=1920:1080[v1out];" .
                                 "[v2]scale_cuda=1280:720[v2out];" .
                                 "[v3]scale_cuda=854:480[v3out]\"";
                break;

            case 'qsv':
                $hwInputOpts = ""; 
                $encoder = "h264_qsv";
                $encodeOpts = "-preset medium";
                
                $filterComplex = "\"[0:v]split=3[v1][v2][v3];" .
                                 "[v1]scale=1920:1080[v1out];" .
                                 "[v2]scale=1280:720[v2out];" .
                                 "[v3]scale=854:480[v3out]\"";
                break;

            case 'vaapi':
                 $hwInputOpts = "-hwaccel vaapi -hwaccel_output_format vaapi -vaapi_device /dev/dri/renderD128";
                 $encoder = "h264_vaapi";
                 $encodeOpts = "";
                 
                 $filterComplex = "\"[0:v]split=3[v1][v2][v3];" .
                                  "[v1]scale_vaapi=1920:1080[v1out];" .
                                  "[v2]scale_vaapi=1280:720[v2out];" .
                                  "[v3]scale_vaapi=854:480[v3out]\"";
                break;

            default:
                $hwInputOpts = "";
                $encoder = "libx264";
                $encodeOpts = "-preset veryfast";
                
                $filterComplex = "\"[0:v]split=3[v1][v2][v3];" .
                                 "[v1]scale=1920:1080[v1out];" .
                                 "[v2]scale=1280:720[v2out];" .
                                 "[v3]scale=854:480[v3out]\"";
                break;
        }

        $map0 = "-map \"[v1out]\" -c:v:0 {$encoder} -b:v:0 5000k -maxrate:v:0 5350k -bufsize:v:0 7500k {$encodeOpts}";
        $map1 = "-map \"[v2out]\" -c:v:1 {$encoder} -b:v:1 2500k -maxrate:v:1 2675k -bufsize:v:1 3750k {$encodeOpts}";
        $map2 = "-map \"[v3out]\" -c:v:2 {$encoder} -b:v:2 1000k -maxrate:v:2 1070k -bufsize:v:2 1500k {$encodeOpts}";

        $audioMap = "-map a:0 -map a:0 -map a:0 -c:a aac -b:a 128k -ar 48000";

        $hlsFlags = "-f hls -hls_time 2 -hls_playlist_type vod -hls_flags independent_segments";
        $masterPl = "-master_pl_name master.m3u8";
        
        $streamMap = "-var_stream_map \"v:0,a:0,name:1080p v:1,a:1,name:720p v:2,a:2,name:480p\"";
        
        $segmentFilename = escapeshellarg($outputDir . '/stream_%v_data%03d.ts');
        $playlistFilename = escapeshellarg($outputDir . '/stream_%v.m3u8');

        return sprintf(
            "%s %s %s %s -i %s -filter_complex %s %s %s %s %s %s %s %s -hls_segment_filename %s %s",
            $prefix,
            $ffmpeg,
            $globalOpts,
            $hwInputOpts,
            escapeshellarg($inputFile),
            $filterComplex,
            $map0,
            $map1,
            $map2,
            $audioMap,
            $hlsFlags,
            $masterPl,
            $streamMap,
            $segmentFilename,
            $playlistFilename
        );
    }
}
