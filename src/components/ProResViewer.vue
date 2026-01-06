<template>
	<div class="prores-viewer">
		<!-- Loading State -->
		<div v-if="loading" class="loading-state">
			<div class="spinner" />
			<p>Loading ProRes video...</p>
		</div>

		<!-- Error State -->
		<div v-if="error" class="error-state">
			<p class="error-message">
				{{ error }}
			</p>
		</div>

		<!-- Player Container -->
		<div v-show="!loading && !error" class="video-wrapper">
			<video
				ref="videoRef"
				class="prores-video"
				controls
				autoplay
				playsinline />

			<!-- Quality Selector -->
			<div v-if="qualityLevels.length > 0" class="controls-overlay">
				<label for="quality-select">Quality: </label>
				<select
					id="quality-select"
					v-model="currentLevel"
					class="quality-select"
					@change="handleQualityChange">
					<option :value="-1">
						Auto
					</option>
					<option
						v-for="(level, index) in qualityLevels"
						:key="index"
						:value="index">
						{{ level.height }}p ({{ formatBitrate(level.bitrate) }})
					</option>
				</select>
			</div>
		</div>
	</div>
</template>

<script>
import Hls from 'hls.js/dist/hls.light.min.js'
import { generateUrl } from '@nextcloud/router'

export default {
	name: 'ProResViewer',
	props: {
		fileId: {
			type: [Number, String],
			required: true,
		},
		playlistUrl: {
			type: String,
			default: '',
		},
	},
	data() {
		return {
			hls: null,
			loading: true,
			error: null,
			qualityLevels: [],
			currentLevel: -1,
		}
	},
	computed: {
		sourceUrl() {
			if (this.playlistUrl) {
				return this.playlistUrl
			}
			// Generate URL using Nextcloud router if not provided
			// Assuming a standard route pattern for file retrieval/stream
			return generateUrl('/apps/nextcloudproressupport/hls/{fileId}', {
				fileId: this.fileId,
			})
		},
	},
	mounted() {
		this.initPlayer()
	},
	beforeDestroy() {
		this.destroyPlayer()
	},
	methods: {
		initPlayer() {
			const video = this.$refs.videoRef

			if (Hls.isSupported()) {
				this.hls = new Hls({
					enableWorker: true,
					lowLatencyMode: true,
					backBufferLength: 90,
					maxBufferLength: 30,
					maxMaxBufferLength: 60,
				})

				this.hls.loadSource(this.sourceUrl)
				this.hls.attachMedia(video)

				this.hls.on(Hls.Events.MANIFEST_PARSED, (event, data) => {
					console.debug('Manifest parsed', data)
					this.loading = false
					this.qualityLevels = data.levels
					video.play().catch((e) => {
						console.warn('Autoplay prevented:', e)
					})
				})

				this.hls.on(Hls.Events.ERROR, (event, data) => {
					console.error('HLS Error:', data)
					if (data.fatal) {
						switch (data.type) {
						case Hls.ErrorTypes.NETWORK_ERROR:
							this.hls.startLoad()
							break
						case Hls.ErrorTypes.MEDIA_ERROR:
							this.hls.recoverMediaError()
							break
						default:
							this.destroyPlayer()
							this.error = `Playback error: ${data.details}`
							this.loading = false
							break
						}
					}
				})
			} else if (video.canPlayType('application/vnd.apple.mpegurl')) {
				// Native HLS support (Safari)
				video.src = this.sourceUrl
				video.addEventListener('loadedmetadata', () => {
					this.loading = false
					video.play().catch((e) => {
						console.warn('Autoplay prevented:', e)
					})
				})
				video.addEventListener('error', (e) => {
					console.error('Native Video Error:', e)
					this.error = 'Error loading video natively'
					this.loading = false
				})
			} else {
				this.error = 'Your browser does not support HLS playback.'
				this.loading = false
			}
		},
		destroyPlayer() {
			if (this.hls) {
				this.hls.destroy()
				this.hls = null
			}
		},
		handleQualityChange() {
			if (this.hls) {
				this.hls.currentLevel = this.currentLevel
			}
		},
		formatBitrate(bits) {
			if (!bits) return 'Unknown'
			return (bits / 1000 / 1000).toFixed(1) + ' Mbps'
		},
	},
}
</script>

<style scoped lang="scss">
.prores-viewer {
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	width: 100%;
	background-color: #000;
	min-height: 400px;
	position: relative;
	border-radius: var(--border-radius-large, 12px);
	overflow: hidden;

	.loading-state,
	.error-state {
		display: flex;
		flex-direction: column;
		align-items: center;
		color: #fff;
		padding: 20px;
	}

	.spinner {
		border: 4px solid rgba(255, 255, 255, 0.3);
		border-radius: 50%;
		border-top: 4px solid #fff;
		width: 40px;
		height: 40px;
		animation: spin 1s linear infinite;
		margin-bottom: 10px;
	}

	.error-message {
		color: #ff5555;
	}

	.video-wrapper {
		width: 100%;
		height: 100%;
		position: relative;

		video {
			width: 100%;
			height: 100%;
			display: block;
		}

		.controls-overlay {
			position: absolute;
			top: 10px;
			right: 10px;
			background: rgba(0, 0, 0, 0.6);
			padding: 5px 10px;
			border-radius: 4px;
			color: #fff;
			z-index: 10;

			label {
				margin-right: 5px;
				font-size: 0.9em;
			}

			select {
				background: rgba(255, 255, 255, 0.1);
				border: 1px solid rgba(255, 255, 255, 0.3);
				color: #fff;
				border-radius: 3px;
				padding: 2px 5px;
				font-size: 0.9em;

				option {
					background: #333;
					color: #fff;
				}
			}
		}
	}
}

@keyframes spin {
	0% { transform: rotate(0deg); }
	100% { transform: rotate(360deg); }
}
</style>
