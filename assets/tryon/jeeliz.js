// Live mirror on the Jeeliz VTO engine with studio-digitised GlassesDB frames.
// Public API only (start, load, pause/resume, set_scale, capture_image, adjust mode); the engine itself is not modified.
//
// The engine reads one camera stream for its whole life, and its destroy() leaves a face-detection timer running on a dead
// WebGL context. So it is started once per page and never destroyed. It reads our own canvas stream, into which we draw the
// real camera or an uploaded photo; switching source is just drawing something else, and closing switches the camera off.
const SCRIPT = '/vendor/jeeliz/JeelizVTOWidget.js';
const feed = Object.assign(document.createElement('canvas'), {width: 1280, height: 720});
const paint = feed.getContext('2d');
const DETECTOR = '/vendor/mediapipe/';
let scriptReady = null, engineReady = null, detector = null, paused = false, source = null, frame = 0, camera = null, stage = null, onFaceChange = () => {};

// The engine mis-draws on high-density screens: at devicePixelRatio 2 it renders the picture twice as large from the bottom
// corner, so phones see a chest instead of a face. While the mirror is open, the page reports a ratio of 1 to it.
const realRatio = Object.getOwnPropertyDescriptor(window, 'devicePixelRatio');
function lowDensity(on) {
  if (on) Object.defineProperty(window, 'devicePixelRatio', {get: () => 1, configurable: true});
  else if (realRatio) Object.defineProperty(window, 'devicePixelRatio', realRatio); else delete window.devicePixelRatio;
}

const loadScript = () => (scriptReady ??= new Promise((resolve, reject) => {
  const script = Object.assign(document.createElement('script'), {src: SCRIPT, async: true});
  script.onload = resolve;
  script.onerror = () => { scriptReady = null; reject(Object.assign(new Error('engine-unavailable'), {code: 'engine-unavailable'})); };
  document.head.append(script);
}));

// The engine shows the full height of its input and a centred strip as wide as the stage allows (measured with a grid).
// The camera is cover-fitted as is; the engine mirrors its input, so the camera ends up mirrored as people expect.
function draw() {
  frame = requestAnimationFrame(draw);
  const media = source?.media, w = source?.width, h = source?.height;
  if (!media || !w || !h) return;
  if (source.photo) { const key = visibleWidth(); if (source.key !== key) compose(source, key); return; }
  const scale = Math.max(feed.width / w, feed.height / h);
  paint.setTransform(1, 0, 0, 1, 0, 0);
  paint.drawImage(media, (feed.width - w * scale) / 2, (feed.height - h * scale) / 2, w * scale, h * scale);
}

const visibleWidth = () => Math.round(Math.min(feed.width, feed.height * (stage?.clientWidth / stage?.clientHeight || 1)));

// A photo is drawn once per stage size: pre-flipped (the engine flips it back), the eyes levelled and the face centred
// in the visible strip at a set size, over a blurred copy so no edge shows. Without a detected face: cover-fit, face
// assumed about 30 % down as in most portraits.
function compose(photo, visible) {
  const {media, width: w, height: h, face} = photo;
  photo.key = visible;
  paint.setTransform(-1, 0, 0, 1, feed.width, 0);
  const cover = Math.max(feed.width / w, feed.height / h), dw = w * cover, dh = h * cover;
  if (!face) { paint.drawImage(media, (feed.width - dw) / 2, Math.min(0, Math.max(feed.height - dh, feed.height / 2 - dh * 0.3)), dw, dh); return; }
  paint.filter = 'blur(28px)';
  paint.drawImage(media, (feed.width - dw) / 2, (feed.height - dh) / 2, dw, dh);
  paint.filter = 'none';
  const scale = visible * 0.42 / face.width; // face width as a share of what the stage shows
  paint.translate(feed.width / 2, feed.height * 0.44);
  paint.rotate(-face.roll);
  paint.drawImage(media, -face.x * scale, -face.y * scale, w * scale, h * scale);
  paint.setTransform(1, 0, 0, 1, 0, 0);
}

// MediaPipe face detector (Apache-2.0, files in /vendor/mediapipe), loaded only when someone tries on a photo.
// Returns the eye midpoint, face width and eye-line angle in image pixels, or null. The model sees its input at 128 px, so a
// small face (a photo taken from afar) is searched for again in ever smaller overlapping tiles.
async function findFace(image) {
  try {
    detector ??= (async () => {
      const url = DETECTOR + 'vision_bundle.mjs'; // a variable keeps esbuild from bundling the vendor file
      const {FilesetResolver, FaceDetector} = await import(url);
      return FaceDetector.createFromOptions(await FilesetResolver.forVisionTasks(DETECTOR.slice(0, -1)),
        {baseOptions: {modelAssetPath: DETECTOR + 'blaze_face_short_range.tflite'}, runningMode: 'IMAGE', minDetectionConfidence: 0.5});
    })();
    const model = await detector, W = image.naturalWidth, H = image.naturalHeight, tile = document.createElement('canvas');
    for (const n of [1, 2, 3, 4]) {
      const sw = n === 1 ? W : W * 1.5 / n, sh = n === 1 ? H : H * 1.5 / n, faces = [];
      Object.assign(tile, {width: sw, height: sh});
      for (let i = 0; i < n; i++) for (let j = 0; j < n; j++) {
        const sx = n === 1 ? 0 : i * (W - sw) / (n - 1), sy = n === 1 ? 0 : j * (H - sh) / (n - 1);
        tile.getContext('2d').drawImage(image, sx, sy, sw, sh, 0, 0, sw, sh);
        for (const face of model.detect(tile).detections) faces.push({face, sx, sy, sw, sh});
      }
      const best = faces.sort((a, b) => b.face.boundingBox.width - a.face.boundingBox.width)[0];
      if (!best) continue;
      const [left, right] = best.face.keypoints.slice(0, 2).map(k => ({x: best.sx + k.x * best.sw, y: best.sy + k.y * best.sh})).sort((a, b) => a.x - b.x);
      return {x: (left.x + right.x) / 2, y: (left.y + right.y) / 2, width: best.face.boundingBox.width, roll: Math.atan2(right.y - left.y, right.x - left.x)};
    }
    return null;
  } catch (error) { detector = null; console.warn('face detector unavailable', error); return null; }
}

// Only this module opens the real camera; the engine is always handed the feed (it retries getUserMedia on its own later,
// which would otherwise ask for the camera even while someone is trying on a photo).
const realGetUserMedia = navigator.mediaDevices?.getUserMedia?.bind(navigator.mediaDevices);

async function openCamera() {
  if (!realGetUserMedia) throw Object.assign(new Error('no camera'), {code: 'camera-unavailable'});
  let stream;
  try { stream = await realGetUserMedia({audio: false, video: {facingMode: 'user', width: {ideal: 1280}, height: {ideal: 720}}}); }
  catch (error) { throw Object.assign(error, {code: error.name === 'NotAllowedError' ? 'camera-denied' : 'camera-unavailable'}); }
  const video = Object.assign(document.createElement('video'), {muted: true, playsInline: true, srcObject: stream});
  await video.play();
  return {media: video, width: video.videoWidth, height: video.videoHeight, stream};
}

function openPhoto(file) {
  return new Promise((resolve, reject) => {
    const image = new Image();
    image.onload = async () => { URL.revokeObjectURL(image.src); resolve({media: image, width: image.naturalWidth, height: image.naturalHeight, photo: true, face: await findFace(image)}); };
    image.onerror = () => reject(Object.assign(new Error('photo-unreadable'), {code: 'photo-unreadable'}));
    image.src = URL.createObjectURL(file);
  });
}

function startEngine({placeHolder, canvas, sku}) {
  return (engineReady ??= (async () => {
    await loadScript();
    const feedStream = feed.captureStream(30);
    navigator.mediaDevices.getUserMedia = async () => feedStream; // the engine's "camera" is our feed, for good
    try {
      await new Promise((resolve, reject) => window.JEELIZVTOWIDGET.start({
        placeHolder, canvas, sku, isShadow: true,
        searchImageColor: 0xf3efe6, searchImageRotationSpeed: -0.002,
        faceDetectionCallback: found => onFaceChange(found), faceDetectionInterval: 400,
        callbackReady: resolve,
        onError: code => reject(Object.assign(new Error(code), {code})),
      }));
    } catch (error) { engineReady = null; throw error; }
  })());
}

/**
 * Show the mirror in `placeHolder` (holding canvas#JeelizVTOWidgetCanvas) on `sku`, from the camera or a photo File.
 * Rejects with error.code: camera-denied, camera-unavailable, photo-unreadable, engine-unavailable, INVALID_SKU or FATAL.
 */
export async function start({placeHolder, canvas, sku, photo = null, onFace = () => {}}) {
  const next = photo ? await openPhoto(photo) : await openCamera();
  releaseCamera();
  source = next; camera = next.stream ?? null; stage = placeHolder;
  onFaceChange = onFace;
  if (!frame) draw();
  lowDensity(true);
  await startEngine({placeHolder, canvas, sku});
  if (paused) { await window.JEELIZVTOWIDGET.resume(false); paused = false; }
  window.JEELIZVTOWIDGET.resize(placeHolder.clientWidth, placeHolder.clientHeight);
  await load(sku);
}

export const isRunning = () => Boolean(source) && !paused;
export const load = sku => new Promise(resolve => window.JEELIZVTOWIDGET.load(sku, resolve));
export const setScale = scale => isRunning() && window.JEELIZVTOWIDGET.set_scale(scale);
export const adjust = on => isRunning() && (on ? window.JEELIZVTOWIDGET.enter_ajustMode() : window.JEELIZVTOWIDGET.exit_ajustMode());
export const prefetch = sku => loadScript().then(() => window.JEELIZVTOWIDGET.preFetch?.(sku)).catch(() => {});

/** Snapshot of the fitting as a PNG blob. */
export function snapshot() {
  return new Promise(resolve => window.JEELIZVTOWIDGET.capture_image(15, image => image.toBlob(resolve, 'image/png'), false));
}

function releaseCamera() {
  camera?.getTracks().forEach(track => track.stop());
  camera = null;
}

/** Pause the engine and switch the camera off (the camera light must go out when the studio closes). */
export async function stop() {
  releaseCamera();
  source = null;
  cancelAnimationFrame(frame); frame = 0;
  onFaceChange = () => {};
  lowDensity(false);
  if (engineReady && !paused) { paused = true; try { await engineReady; await window.JEELIZVTOWIDGET.pause(false); } catch { /* never started */ } }
}
