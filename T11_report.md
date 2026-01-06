Task T11: Create EXRViewer.vue component - Completed

**Context:**
- Working directory: /mnt/work/dev/nextcloudproressupport
- Created file: /mnt/work/dev/nextcloudproressupport/src/components/EXRViewer.vue

**Summary of Features:**
- **Three.js Integration:** Uses WebGLRenderer, OrthographicCamera, and Scene to render EXR content.
- **EXR Loading:** Implements EXRLoader with HalfFloatType for high dynamic range support.
- **Tone Mapping:**
  - Exposure slider (0.1 - 5.0).
  - Algorithm selector (None, Linear, Reinhard, Cineon, ACES Filmic, AgX).
  - Defaults to ACES Filmic.
- **Navigation:**
  - Zoom via mouse wheel (modifies camera projection).
  - Pan via mouse drag.
  - "Reset View" button to center and fit image.
- **UI/UX:**
  - Dark mode styled control panel overlay.
  - File info display (dimensions, type).
  - Layer selector (placeholder).
- **Lifecycle Management:** Proper disposal of renderer, scene, textures, and geometries in `beforeDestroy`.

**Notes:**
- Validated `EXRLoader` import path.
- Used Vue 2 Options API syntax as per project context.
