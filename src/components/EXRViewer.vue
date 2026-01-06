<template>
	<div class="exr-viewer">
		<div ref="canvasContainer"
			class="canvas-container"
			@mousedown="onMouseDown"
			@mousemove="onMouseMove"
			@mouseup="onMouseUp"
			@mouseleave="onMouseUp"
			@wheel="onWheel" />

		<div class="controls-panel">
			<div class="panel-section file-info">
				<h3>File Info</h3>
				<div v-if="fileInfo">
					<p>Dimensions: {{ fileInfo.width }} x {{ fileInfo.height }}</p>
					<p>Type: {{ fileInfo.type }}</p>
					<p>Compression: {{ fileInfo.compression }}</p>
				</div>
				<div v-else>
					<p>Loading...</p>
				</div>
			</div>

			<div class="panel-section">
				<h3>Tone Mapping</h3>
				<div class="control-group">
					<label>Algorithm:</label>
					<select v-model="selectedToneMapping" @change="updateToneMapping">
						<option v-for="option in toneMappingOptions" :key="option.value" :value="option.value">
							{{ option.label }}
						</option>
					</select>
				</div>
				<div class="control-group">
					<label>Exposure: {{ exposure }}</label>
					<input v-model.number="exposure"
						type="range"
						min="0.1"
						max="5.0"
						step="0.1"
						@input="updateExposure">
				</div>
			</div>

			<div class="panel-section">
				<h3>Layers</h3>
				<div class="control-group">
					<label>Select Layer:</label>
					<select v-model="selectedLayer" disabled>
						<option value="default">
							Default Layer
						</option>
						<!-- Placeholder for multi-layer support -->
					</select>
				</div>
			</div>

			<div class="panel-section">
				<button @click="resetView">
					Reset View
				</button>
			</div>
		</div>

		<div v-if="error" class="error-message">
			{{ error }}
		</div>
	</div>
</template>

<script>
import * as THREE from 'three'
import { EXRLoader } from 'three/examples/jsm/loaders/EXRLoader.js'

export default {
	name: 'EXRViewer',
	props: {
		fileId: {
			type: [String, Number],
			required: true,
		},
		fileUrl: {
			type: String,
			required: true,
		},
	},
	data() {
		return {
			// Three.js objects
			renderer: null,
			scene: null,
			camera: null,
			mesh: null,
			texture: null,

			// State
			exposure: 1.0,
			selectedToneMapping: THREE.ACESFilmicToneMapping,
			toneMappingOptions: [
				{ label: 'None', value: THREE.NoToneMapping },
				{ label: 'Linear', value: THREE.LinearToneMapping },
				{ label: 'Reinhard', value: THREE.ReinhardToneMapping },
				{ label: 'Cineon', value: THREE.CineonToneMapping },
				{ label: 'ACES Filmic', value: THREE.ACESFilmicToneMapping },
				{ label: 'AgX', value: THREE.AgXToneMapping },
			],
			selectedLayer: 'default',
			fileInfo: null,
			error: null,

			// Interaction
			isDragging: false,
			lastMousePosition: { x: 0, y: 0 },
			zoom: 1,
			pan: { x: 0, y: 0 },
		}
	},
	watch: {
		fileUrl: {
			handler: 'loadEXR',
		},
	},
	mounted() {
		this.initThree()
		this.loadEXR()
		window.addEventListener('resize', this.onWindowResize)
	},
	beforeDestroy() {
		window.removeEventListener('resize', this.onWindowResize)
		this.dispose()
	},
	methods: {
		initThree() {
			const container = this.$refs.canvasContainer
			const width = container.clientWidth
			const height = container.clientHeight

			// Scene
			this.scene = new THREE.Scene()
			this.scene.background = new THREE.Color(0x1a1a1a) // Dark gray background

			// Camera (Orthographic for 2D viewing)
			// Frustum size will be adjusted based on image aspect ratio later
			this.camera = new THREE.OrthographicCamera(
				width / -2, width / 2,
				height / 2, height / -2,
				1, 1000,
			)
			this.camera.position.z = 10

			// Renderer
			this.renderer = new THREE.WebGLRenderer({ antialias: true })
			this.renderer.setSize(width, height)
			this.renderer.setPixelRatio(window.devicePixelRatio)

			// Tone Mapping Setup
			this.renderer.toneMapping = this.selectedToneMapping
			this.renderer.toneMappingExposure = this.exposure
			this.renderer.outputColorSpace = THREE.SRGBColorSpace

			container.appendChild(this.renderer.domElement)
		},

		loadEXR() {
			if (!this.fileUrl || !this.renderer) return

			this.error = null
			const loader = new EXRLoader()
			loader.setDataType(THREE.HalfFloatType)

			loader.load(
				this.fileUrl,
				(texture) => {
					this.texture = texture

					// Get image info
					const image = texture.image
					this.fileInfo = {
						width: image.width,
						height: image.height,
						type: 'HalfFloat', // EXRLoader with HalfFloatType
						compression: 'Unknown', // EXRLoader doesn't easily expose this without parsing header manually
					}

					// Cleanup old mesh
					if (this.mesh) {
						this.scene.remove(this.mesh)
						this.mesh.geometry.dispose()
						this.mesh.material.dispose()
					}

					// Create Plane
					// Adjust geometry to match image aspect ratio
					// We'll normalize size so usually height is fixed or we map pixel 1:1 at zoom 1
					const aspect = image.width / image.height
					const geometry = new THREE.PlaneGeometry(image.width, image.height)

					const material = new THREE.MeshBasicMaterial({
						map: texture,
						side: THREE.DoubleSide,
					})

					this.mesh = new THREE.Mesh(geometry, material)
					this.scene.add(this.mesh)

					this.resetView()
					this.renderScene()
				},
				(progress) => {
					// console.log((progress.loaded / progress.total * 100) + '% loaded')
				},
				(error) => {
					console.error('An error happened loading EXR', error)
					this.error = 'Failed to load EXR file.'
				},
			)
		},

		updateToneMapping() {
			if (this.renderer) {
				this.renderer.toneMapping = Number(this.selectedToneMapping)
				this.mesh.material.needsUpdate = true
				this.renderScene()
			}
		},

		updateExposure() {
			if (this.renderer) {
				this.renderer.toneMappingExposure = Number(this.exposure)
				this.renderScene()
			}
		},

		onWindowResize() {
			if (!this.renderer || !this.$refs.canvasContainer) return

			const container = this.$refs.canvasContainer
			const width = container.clientWidth
			const height = container.clientHeight

			this.renderer.setSize(width, height)

			// Update camera frustum to match container
			// We keep the scale logic consistent
			this.updateCameraProjection()

			this.renderScene()
		},

		updateCameraProjection() {
			const container = this.$refs.canvasContainer
			const width = container.clientWidth
			const height = container.clientHeight

			// Adjust camera so that (0,0) is center and units are pixels
			// but scaled by zoom
			const halfW = width / 2 / this.zoom
			const halfH = height / 2 / this.zoom

			this.camera.left = -halfW + this.pan.x
			this.camera.right = halfW + this.pan.x
			this.camera.top = halfH + this.pan.y
			this.camera.bottom = -halfH + this.pan.y

			this.camera.updateProjectionMatrix()
		},

		resetView() {
			this.zoom = 1
			this.pan = { x: 0, y: 0 }

			if (this.fileInfo && this.$refs.canvasContainer) {
				// Fit to screen by default?
				const container = this.$refs.canvasContainer
				const scaleX = container.clientWidth / this.fileInfo.width
				const scaleY = container.clientHeight / this.fileInfo.height
				this.zoom = Math.min(scaleX, scaleY) * 0.9 // 90% fit
			}

			this.updateCameraProjection()
			this.renderScene()
		},

		onMouseDown(event) {
			this.isDragging = true
			this.lastMousePosition = { x: event.clientX, y: event.clientY }
		},

		onMouseMove(event) {
			if (!this.isDragging) return

			const deltaX = event.clientX - this.lastMousePosition.x
			const deltaY = event.clientY - this.lastMousePosition.y

			// Pan moves the camera view
			// Since we are manipulating camera frustum, moving camera right means moving view left
			// So dragging content right means moving camera left
			// The unit is pixels / zoom

			this.pan.x -= deltaX / this.zoom
			this.pan.y += deltaY / this.zoom // Y is inverted in screen coords vs 3D usually, but orthographic top/bottom...
			// Screen Y goes down, 3D Y goes up.
			// Dragging down (positive deltaY) should move image down.
			// To move image down, camera must move up.
			// Wait, let's re-verify.
			// Camera sees [bottom, top]. top > bottom.
			// If I pan image down, I want to see what is above.
			// So camera center moves up (positive Y).
			// deltaY is +ve when moving mouse down.
			// So we add deltaY / zoom to pan.y (camera Y offset).

			this.lastMousePosition = { x: event.clientX, y: event.clientY }
			this.updateCameraProjection()
			this.renderScene()
		},

		onMouseUp() {
			this.isDragging = false
		},

		onWheel(event) {
			event.preventDefault()

			const zoomSpeed = 0.1
			const direction = event.deltaY > 0 ? -1 : 1
			const factor = 1 + direction * zoomSpeed

			// Zoom around mouse position could be complex, let's just zoom center for now
			// or simple zoom
			const newZoom = this.zoom * factor

			// Clamp zoom
			if (newZoom > 0.01 && newZoom < 100) {
				this.zoom = newZoom
				this.updateCameraProjection()
				this.renderScene()
			}
		},

		renderScene() {
			if (this.renderer && this.scene && this.camera) {
				this.renderer.render(this.scene, this.camera)
			}
		},

		dispose() {
			if (this.renderer) {
				this.renderer.dispose()
				// Remove canvas
				const container = this.$refs.canvasContainer
				if (container && this.renderer.domElement) {
					container.removeChild(this.renderer.domElement)
				}
			}
			if (this.texture) {
				this.texture.dispose()
			}
			if (this.mesh) {
				this.mesh.geometry.dispose()
				this.mesh.material.dispose()
			}
		},
	},
}
</script>

<style scoped lang="scss">
.exr-viewer {
	position: relative;
	width: 100%;
	height: 100%;
	min-height: 500px;
	background-color: #000;
	overflow: hidden;
	font-family: sans-serif;

	.canvas-container {
		width: 100%;
		height: 100%;
		cursor: grab;

		&:active {
			cursor: grabbing;
		}
	}

	.error-message {
		position: absolute;
		top: 50%;
		left: 50%;
		transform: translate(-50%, -50%);
		color: #ff5555;
		background: rgba(0, 0, 0, 0.8);
		padding: 20px;
		border-radius: 4px;
	}

	.controls-panel {
		position: absolute;
		top: 20px;
		right: 20px;
		width: 250px;
		background-color: rgba(30, 30, 30, 0.9);
		color: #e0e0e0;
		padding: 15px;
		border-radius: 8px;
		box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3);
		backdrop-filter: blur(5px);
		max-height: 90vh;
		overflow-y: auto;

		h3 {
			margin-top: 0;
			margin-bottom: 10px;
			font-size: 16px;
			border-bottom: 1px solid #444;
			padding-bottom: 5px;
		}

		.panel-section {
			margin-bottom: 20px;

			&:last-child {
				margin-bottom: 0;
			}
		}

		.control-group {
			margin-bottom: 10px;

			label {
				display: block;
				margin-bottom: 5px;
				font-size: 12px;
				color: #aaa;
			}

			select, input[type="range"] {
				width: 100%;
				background: #333;
				border: 1px solid #555;
				color: white;
				padding: 5px;
				border-radius: 4px;
			}

			input[type="range"] {
				padding: 0;
				margin-top: 5px;
			}
		}

		button {
			width: 100%;
			padding: 8px;
			background-color: #0082c9; // Nextcloud blue-ish
			color: white;
			border: none;
			border-radius: 4px;
			cursor: pointer;
			transition: background-color 0.2s;

			&:hover {
				background-color: #009ce2;
			}
		}
	}
}
</style>
