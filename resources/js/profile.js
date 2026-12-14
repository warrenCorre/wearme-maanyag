/**
 * The Profile page: a piece of woven cloth that ripples where the pointer brushes it, a hang tag that
 * swings with it, and the window for choosing and framing a photo.
 *
 * Everything that moves shares one loop. It stops by itself once the cloth has settled, so a page left
 * open costs nothing. Without WebGL, or with reduced motion, a still piece of cloth is shown instead.
 */

const MAX_RIPPLES = 8;

const VERTEX = 'attribute vec2 p; void main() { gl_Position = vec4(p, 0.0, 1.0); }';

const FRAGMENT = `
precision highp float;
uniform vec2 uSize;
uniform float uDensity;
uniform float uPhase;
uniform vec2 uLight;
uniform vec3 uRipples[${MAX_RIPPLES}];

float random(float n) {
    return fract(sin(n * 12.9898) * 43758.5453);
}

// Long folds that fall from the top edge and bend a little on the way down.
float height(vec2 p) {
    float bend = 0.30 * sin(p.y * 1.5 + p.x * 0.55 + uPhase * 0.8) + 0.07 * sin(p.y * 3.6 - p.x * 1.3 - uPhase * 1.2);
    float u = p.x + p.y * 0.42 + bend;
    float depth = 0.72 + 0.28 * sin(p.x * 0.9 + p.y * 0.8 + 1.0);
    float h = 0.215 * depth * sin(u * 3.7 + 0.5 * sin(u * 1.35));
    h += 0.085 * sin(u * 7.9 + 1.3 + 0.8 * sin(p.y * 1.3 + uPhase));
    h += 0.026 * sin(u * 17.0 + p.y * 2.6);

    for (int i = 0; i < ${MAX_RIPPLES}; i++) {
        vec3 r = uRipples[i];
        vec2 away = (p - r.xy) * vec2(1.0, 0.62);
        float d2 = dot(away, away);
        h += 0.11 * cos(sqrt(d2 + 0.0004) * 6.0) * sin(r.z * 6.5) * exp(-d2 * 3.2 - r.z * 1.7) * step(0.0, r.z);
    }

    return h;
}

void main() {
    vec2 p = gl_FragCoord.xy / uSize.y;
    float e = 0.008;
    float h = height(p);
    vec3 n = normalize(vec3((h - height(p + vec2(e, 0.0))) / e, (h - height(p + vec2(0.0, e))) / e, 1.55));

    // Light from the upper left that leans towards the pointer.
    vec3 light = normalize(vec3(-0.55 + (uLight.x - p.x) * 0.10, 0.50 + (uLight.y - p.y) * 0.10, 0.95));
    vec3 halfway = normalize(light + vec3(0.0, 0.0, 1.0));
    float diffuse = clamp(dot(n, light) * 0.62 + 0.38, 0.0, 1.0);
    float shine = pow(max(dot(n, halfway), 0.0), 22.0);
    float valley = smoothstep(-0.30, 0.20, h);

    vec3 deep = vec3(0.420, 0.060, 0.205);
    vec3 body = vec3(0.790, 0.155, 0.385);
    vec3 glow = vec3(0.975, 0.560, 0.710);
    vec3 color = mix(deep, body, smoothstep(0.28, 0.98, diffuse) * (0.62 + 0.38 * valley));
    color = mix(color, glow, shine * 0.40);

    // Woven threads: a diagonal twill that follows the folds, with every thread a little different.
    vec2 w = gl_FragCoord.xy / uDensity + n.xy * 7.0;
    float across = (w.x + w.y) / 3.2;
    float thread = 1.0 - 2.0 * abs(fract(across) - 0.5);
    float weft = 0.5 + 0.5 * sin((w.x - w.y) * 1.35);
    color *= 0.925 + 0.105 * thread + 0.035 * weft + 0.05 * (random(floor(across)) - 0.5);

    gl_FragColor = vec4(color, 1.0);
}`;

/**
 * @param {HTMLCanvasElement} canvas
 * @returns {{resize: () => void, draw: (state: object) => void}|null}
 */
function createCloth(canvas) {
    const gl = canvas.getContext('webgl', { antialias: false, alpha: false, powerPreference: 'low-power' });

    if (!gl) {
        return null;
    }

    const program = gl.createProgram();

    for (const [type, source] of [[gl.VERTEX_SHADER, VERTEX], [gl.FRAGMENT_SHADER, FRAGMENT]]) {
        const shader = gl.createShader(type);

        gl.shaderSource(shader, source);
        gl.compileShader(shader);
        gl.attachShader(program, shader);
    }

    gl.linkProgram(program);

    if (!gl.getProgramParameter(program, gl.LINK_STATUS)) {
        return null;
    }

    const position = gl.getAttribLocation(program, 'p');
    const uniform = (name) => gl.getUniformLocation(program, name);
    const uniforms = { size: uniform('uSize'), density: uniform('uDensity'), phase: uniform('uPhase'), light: uniform('uLight'), ripples: uniform('uRipples') };
    const rippleData = new Float32Array(MAX_RIPPLES * 3);

    gl.useProgram(program);
    gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer());
    gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW);
    gl.enableVertexAttribArray(position);
    gl.vertexAttribPointer(position, 2, gl.FLOAT, false, 0, 0);

    return {
        resize() {
            const density = Math.min(window.devicePixelRatio || 1, 1.5);

            canvas.width = Math.max(1, Math.round(canvas.clientWidth * density));
            canvas.height = Math.max(1, Math.round(canvas.clientHeight * density));
            gl.viewport(0, 0, canvas.width, canvas.height);
            gl.uniform2f(uniforms.size, canvas.width, canvas.height);
            gl.uniform1f(uniforms.density, density);
        },
        draw({ phase, light, ripples }) {
            for (let i = 0; i < MAX_RIPPLES; i++) {
                const ripple = ripples[i];

                rippleData.set(ripple ? [ripple.x, ripple.y, ripple.age] : [0, 0, -1], i * 3);
            }

            gl.uniform1f(uniforms.phase, phase);
            gl.uniform2f(uniforms.light, light.x, light.y);
            gl.uniform3fv(uniforms.ripples, rippleData);
            gl.drawArrays(gl.TRIANGLES, 0, 3);
        },
    };
}

function initCloth(area) {
    const canvas = area.querySelector('canvas');
    const tag = area.querySelector('[data-hang-tag]');
    const cloth = createCloth(canvas);
    const still = window.prefersReducedMotion();
    const state = { phase: 1.4, light: { x: 1.5, y: 0.95 }, ripples: [] };
    const lightGoal = { ...state.light };
    const swing = { angle: -13, speed: 0 };
    let energy = 1;
    let last = 0;
    let frame = 0;

    if (cloth) {
        cloth.resize();
        cloth.draw(state);
        area.classList.add('has-cloth');
        new ResizeObserver(() => {
            cloth.resize();
            cloth.draw(state);
        }).observe(canvas);
        canvas.addEventListener('webglcontextlost', () => area.classList.remove('has-cloth'));
    }

    if (still) {
        return;
    }

    const step = (now) => {
        const delta = Math.min((now - last) / 1000, 0.04);

        last = now;
        energy *= Math.exp(-delta * 0.95);
        state.phase += delta * energy * 1.5;
        state.ripples = state.ripples.filter((ripple) => (ripple.age += delta) < 2.6);
        state.light.x += (lightGoal.x - state.light.x) * (1 - Math.exp(-delta * 5));
        state.light.y += (lightGoal.y - state.light.y) * (1 - Math.exp(-delta * 5));

        // The tag is a pendulum: gravity pulls it back and the air slows it down.
        swing.speed += (-34 * swing.angle - 1.9 * swing.speed) * delta;
        swing.angle += swing.speed * delta;
        tag.style.setProperty('--swing', `${swing.angle.toFixed(2)}deg`);
        tag.style.setProperty('--twist', `${Math.max(-26, Math.min(26, swing.speed * 0.32)).toFixed(2)}deg`);

        cloth?.draw(state);

        const settled = energy < 0.015 && state.ripples.length === 0 && Math.abs(swing.angle) < 0.05 && Math.abs(swing.speed) < 0.2;

        frame = settled ? 0 : requestAnimationFrame(step);
    };

    const wake = () => {
        if (frame === 0) {
            last = performance.now();
            frame = requestAnimationFrame(step);
        }
    };

    if (window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
        let previous = null;

        area.addEventListener('pointermove', (event) => {
            const box = area.getBoundingClientRect();
            const point = { x: (event.clientX - box.left) / box.height, y: 1 - (event.clientY - box.top) / box.height };

            lightGoal.x = point.x;
            lightGoal.y = point.y + 0.15;
            wake();

            if (previous === null) {
                previous = point;

                return;
            }

            // A new ripple starts after each short stroke, so a still hand leaves the cloth alone.
            if (Math.hypot(point.x - previous.x, point.y - previous.y) > 0.14) {
                swing.speed += Math.max(-16, Math.min(16, (point.x - previous.x) * 55));
                energy = Math.max(energy, 0.4);
                state.ripples = [{ ...point, age: 0 }, ...state.ripples].slice(0, MAX_RIPPLES);
                previous = point;
            }
        }, { passive: true });

        area.addEventListener('pointerleave', () => {
            previous = null;
        });
    }

    wake();
}

/** Choose a photo, then drag and zoom it inside the circle. Only the framed square is sent. */
function initPhotoDialog(dialog) {
    const form = dialog.querySelector('[data-photo-form]');
    const input = form.querySelector('input[type="file"]');
    const stage = dialog.querySelector('[data-photo-stage]');
    const canvas = stage.querySelector('canvas');
    const zoom = dialog.querySelector('[data-photo-zoom]');
    const save = dialog.querySelector('[data-photo-save]');
    const error = dialog.querySelector('[data-photo-error]');
    const pending = document.querySelector('[data-profile-photo]');
    const remove = dialog.querySelector('[data-photo-remove]');
    const preview = document.querySelector('[data-photo-preview]');
    let previewUrl;
    const context = canvas.getContext('2d');
    const frame = { x: 0, y: 0, scale: 1 };
    let image = null;
    let drag = null;

    const showError = (message) => {
        error.textContent = message;
        error.hidden = message === '';
    };

    /** Draw the framed square at any size; x and y are offsets in shares of that square. */
    const render = (target, size) => {
        const cover = size / Math.min(image.width, image.height) * frame.scale;
        const width = image.width * cover;
        const height = image.height * cover;
        const limitX = (width / size - 1) / 2;
        const limitY = (height / size - 1) / 2;

        frame.x = Math.max(-limitX, Math.min(limitX, frame.x));
        frame.y = Math.max(-limitY, Math.min(limitY, frame.y));
        target.fillStyle = '#fff';
        target.fillRect(0, 0, size, size);
        target.imageSmoothingQuality = 'high';
        target.drawImage(image, (size - width) / 2 + frame.x * size, (size - height) / 2 + frame.y * size, width, height);
    };

    const draw = () => {
        if (image) {
            render(context, canvas.width);
        }
    };

    const setZoom = (value) => {
        zoom.value = String(value);
        frame.scale = Number(zoom.value);
        draw();
    };

    const load = async (file) => {
        if (!file) {
            return;
        }

        let chosen;

        try {
            chosen = await createImageBitmap(file);
        } catch {
            showError("This photo can't be opened here. Try a JPG, PNG or WEBP.");

            return;
        }

        if (Math.min(chosen.width, chosen.height) < 100) {
            showError('This photo is too small. Choose one at least 100 pixels wide.');

            return;
        }

        image = chosen;
        showError('');
        Object.assign(frame, { x: 0, y: 0 });
        stage.classList.add('has-photo');
        zoom.disabled = false;
        save.disabled = false;
        setZoom(1);
    };

    // Edit applies the crop to the unsaved profile. The camera on My profile still saves immediately.
    const stageChange = (file) => {
        const transfer = new DataTransfer();
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
        }
        if (file) {
            transfer.items.add(file);
            const img = new Image();
            previewUrl = URL.createObjectURL(file);
            img.src = previewUrl;
            img.alt = '';
            img.className = 'h-full w-full object-cover';
            preview.replaceChildren(img);
        } else {
            preview.textContent = Array.from(document.getElementById('name').value.trim())[0]?.toUpperCase() ?? '';
        }
        pending.files = transfer.files;
        document.querySelector('[data-remove-photo]').value = file ? '0' : '1';
        document.querySelector('[data-photo-status]').textContent = file ? 'Save to update your photo.' : 'Save to remove your photo.';
        remove.hidden = !file;
        dialog.close();
    };

    remove?.addEventListener('click', () => stageChange(null));
    dialog.addEventListener('close', () => {
        image?.close();
        image = null;
        input.value = '';
        stage.classList.remove('has-photo');
        zoom.disabled = save.disabled = true;
        showError('');
    });
    document.querySelectorAll('[data-photo-open]').forEach((button) => button.addEventListener('click', () => dialog.showModal()));
    dialog.querySelectorAll('[data-photo-close]').forEach((button) => button.addEventListener('click', () => dialog.close()));
    dialog.querySelectorAll('[data-photo-choose]').forEach((button) => button.addEventListener('click', () => input.click()));
    input.addEventListener('change', () => load(input.files[0]));
    zoom.addEventListener('input', () => setZoom(zoom.value));

    stage.addEventListener('pointerdown', (event) => {
        if (image) {
            drag = { x: event.clientX, y: event.clientY };
            stage.setPointerCapture(event.pointerId);
        }
    });
    stage.addEventListener('pointermove', (event) => {
        if (drag) {
            frame.x += (event.clientX - drag.x) / stage.clientWidth;
            frame.y += (event.clientY - drag.y) / stage.clientWidth;
            drag = { x: event.clientX, y: event.clientY };
            draw();
        }
    });
    ['pointerup', 'pointercancel'].forEach((type) => stage.addEventListener(type, () => {
        drag = null;
    }));
    stage.addEventListener('click', () => {
        if (!image) {
            input.click();
        }
    });
    stage.addEventListener('keydown', (event) => {
        const moves = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };
        const move = moves[event.key];

        if (image && move) {
            event.preventDefault();
            frame.x += move[0] * 0.03;
            frame.y += move[1] * 0.03;
            draw();
        } else if (!image && (event.key === 'Enter' || event.key === ' ')) {
            event.preventDefault();
            input.click();
        }
    });
    stage.addEventListener('wheel', (event) => {
        if (image) {
            event.preventDefault();
            setZoom(Number(zoom.value) - Math.sign(event.deltaY) * 0.08);
        }
    }, { passive: false });
    stage.addEventListener('dragover', (event) => event.preventDefault());
    stage.addEventListener('drop', (event) => {
        event.preventDefault();
        load(event.dataTransfer.files[0]);
    });

    save.addEventListener('click', () => {
        const output = document.createElement('canvas');

        save.disabled = true;
        output.width = 512;
        output.height = 512;
        render(output.getContext('2d'), 512);
        output.toBlob((blob) => {
            if (!dialog.open) {
                return;
            }
            if (!blob) {
                showError('Could not prepare this photo. Please try another image.');
                return;
            }
            const file = new File([blob], 'profile-photo.jpg', { type: blob.type });
            if (pending) {
                stageChange(file);
                return;
            }
            const transfer = new DataTransfer();
            transfer.items.add(file);
            input.files = transfer.files;
            form.requestSubmit();
        }, 'image/jpeg', 0.92);
    });

    if (window.maanyagFormErrors?.photo) {
        dialog.showModal();
        showError(window.maanyagFormErrors.photo[0]);
    }
}

/** In Edit, the name on the cloth follows what is typed. */
function initNamePreview(field) {
    const preview = document.querySelector('[data-name-preview]');

    field.addEventListener('input', () => {
        preview.textContent = field.value.trim() || field.defaultValue;
    });
}

document.querySelectorAll('[data-cloth]').forEach(initCloth);
document.querySelectorAll('form[data-guard-unsaved] #name').forEach(initNamePreview);
document.querySelectorAll('[data-photo-dialog]').forEach(initPhotoDialog);
