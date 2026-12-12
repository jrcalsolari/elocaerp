/**
 * Fundo animado "rede de agentes": uma constelação 3D em rotação lenta, com
 * pulsos de luz (agentes) que percorrem as conexões de nó em nó e acendem os
 * hubs por onde passam. Compartilhado pelo site institucional e pelo login.
 *
 * Canvas 2D puro, sem dependências. Pausa fora da tela/aba oculta e respeita
 * prefers-reduced-motion (renderiza um único quadro estático).
 *
 * @param {HTMLCanvasElement} canvas
 * @param {{centerX?: number, centerY?: number, radius?: number, points?: number, pulses?: number, interactive?: boolean, theme?: 'auto' | 'dark'}} options
 *   theme 'auto' segue a classe `dark` do <html> (site institucional); 'dark' fixa a paleta escura (login).
 * @returns {() => void} função de desmontagem
 */
export function mountAgentNetwork(canvas, options = {}) {
    const opts = {
        centerX: 0.7,
        centerY: 0.5,
        radius: 0.4,
        points: 170,
        pulses: 16,
        interactive: true,
        theme: 'auto',
        ...options,
    };

    const ctx = canvas.getContext('2d');
    if (!ctx) {
        return () => {};
    }

    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const golden = Math.PI * (3 - Math.sqrt(5));

    const nodes = [];
    for (let i = 0; i < opts.points; i += 1) {
        const y = 1 - (i / (opts.points - 1)) * 2;
        const ring = Math.sqrt(1 - y * y);
        const theta = golden * i;
        const scale = 0.9 + Math.random() * 0.18;
        nodes.push({
            x: Math.cos(theta) * ring * scale,
            y: y * scale,
            z: Math.sin(theta) * ring * scale,
            hub: i % 11 === 0,
            flash: 0,
            sx: 0,
            sy: 0,
            depth: 0,
        });
    }

    const adjacency = nodes.map(() => []);
    const edges = [];
    const edgeKeys = new Set();
    nodes.forEach((node, i) => {
        const nearest = nodes
            .map((other, j) => ({ j, d: (node.x - other.x) ** 2 + (node.y - other.y) ** 2 + (node.z - other.z) ** 2 }))
            .filter(({ j }) => j !== i)
            .sort((a, b) => a.d - b.d)
            .slice(0, 3);

        nearest.forEach(({ j }) => {
            const key = i < j ? `${i}-${j}` : `${j}-${i}`;
            if (!edgeKeys.has(key)) {
                edgeKeys.add(key);
                edges.push([i, j]);
                adjacency[i].push(j);
                adjacency[j].push(i);
            }
        });
    });

    const themes = {
        dark: {
            pulses: [
                [56, 189, 248],
                [96, 165, 250],
                [167, 139, 250],
            ],
            edge: [96, 165, 250, 0.04, 0.22],
            node: [148, 197, 255],
            hub: [191, 219, 254],
            orbit: 'rgba(148,163,184,0.10)',
        },
        light: {
            pulses: [
                [2, 132, 199],
                [37, 99, 235],
                [124, 58, 237],
            ],
            edge: [37, 99, 235, 0.05, 0.2],
            node: [59, 130, 246],
            hub: [29, 78, 216],
            orbit: 'rgba(30,64,175,0.12)',
        },
    };
    const palette = themes.dark.pulses;
    const isDarkTheme = () => opts.theme === 'dark' || document.documentElement.classList.contains('dark');
    let theme = isDarkTheme() ? themes.dark : themes.light;

    const spawnPulse = () => {
        const from = Math.floor(Math.random() * nodes.length);
        const neighbors = adjacency[from];
        return {
            from,
            to: neighbors[Math.floor(Math.random() * neighbors.length)],
            prev: -1,
            t: Math.random(),
            speed: 0.006 + Math.random() * 0.01,
            colorIndex: Math.floor(Math.random() * palette.length),
        };
    };
    const pulses = Array.from({ length: opts.pulses }, spawnPulse);

    const makeGlow = (stops) => {
        const sprite = document.createElement('canvas');
        sprite.width = 64;
        sprite.height = 64;
        const spriteCtx = sprite.getContext('2d');
        const gradient = spriteCtx.createRadialGradient(32, 32, 0, 32, 32, 32);
        stops.forEach(([offset, color]) => gradient.addColorStop(offset, color));
        spriteCtx.fillStyle = gradient;
        spriteCtx.fillRect(0, 0, 64, 64);
        return sprite;
    };
    themes.dark.glow = makeGlow([
        [0, 'rgba(255,255,255,1)'],
        [0.18, 'rgba(125,211,252,0.85)'],
        [0.45, 'rgba(59,130,246,0.25)'],
        [1, 'rgba(59,130,246,0)'],
    ]);
    themes.light.glow = makeGlow([
        [0, 'rgba(255,255,255,1)'],
        [0.16, 'rgba(14,165,233,0.9)'],
        [0.45, 'rgba(37,99,235,0.22)'],
        [1, 'rgba(37,99,235,0)'],
    ]);

    let width = 0;
    let height = 0;
    let rotationY = 0;
    let tiltX = 0.32;
    let targetTiltX = 0.32;
    let targetTiltY = 0;
    let tiltY = 0;
    let frame = 0;
    let lastTime = 0;
    let visible = true;

    const resize = () => {
        const rect = canvas.getBoundingClientRect();
        const dpr = Math.min(window.devicePixelRatio || 1, 2);
        width = rect.width;
        height = rect.height;
        canvas.width = Math.max(1, Math.round(width * dpr));
        canvas.height = Math.max(1, Math.round(height * dpr));
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        if (reduceMotion) {
            draw(0);
        }
    };

    const project = () => {
        const compact = width < 768;
        const cx = width * (compact ? 0.5 : opts.centerX);
        const cy = height * (compact ? 0.42 : opts.centerY);
        const radius = Math.min(width, height) * (compact ? 0.46 : opts.radius) * (compact ? 1 : 1.25);
        const cosY = Math.cos(rotationY + tiltY);
        const sinY = Math.sin(rotationY + tiltY);
        const cosX = Math.cos(tiltX);
        const sinX = Math.sin(tiltX);
        const fov = 2.6;

        for (const node of nodes) {
            const x1 = node.x * cosY - node.z * sinY;
            const z1 = node.x * sinY + node.z * cosY;
            const y2 = node.y * cosX - z1 * sinX;
            const z2 = node.y * sinX + z1 * cosX;
            const perspective = fov / (fov + z2);
            node.sx = cx + x1 * radius * perspective;
            node.sy = cy + y2 * radius * perspective;
            node.depth = (1 - z2) / 2;
            node.scale = perspective;
        }

        return { cx, cy, radius };
    };

    const drawOrbit = (cx, cy, radius, tilt, phase) => {
        ctx.save();
        ctx.translate(cx, cy);
        ctx.rotate(tilt);
        ctx.beginPath();
        ctx.ellipse(0, 0, radius * 1.32, radius * 0.34, 0, 0, Math.PI * 2);
        ctx.strokeStyle = theme.orbit;
        ctx.lineWidth = 1;
        ctx.stroke();
        const angle = phase;
        const ox = Math.cos(angle) * radius * 1.32;
        const oy = Math.sin(angle) * radius * 0.34;
        ctx.globalAlpha = Math.sin(angle) > 0 ? 0.95 : 0.35;
        ctx.drawImage(theme.glow, ox - 10, oy - 10, 20, 20);
        ctx.restore();
    };

    const draw = (delta) => {
        ctx.clearRect(0, 0, width, height);
        theme = isDarkTheme() ? themes.dark : themes.light;
        const { cx, cy, radius } = project();
        const [er, eg, eb, edgeBase, edgeDepth] = theme.edge;

        drawOrbit(cx, cy, radius, -0.38, rotationY * 2.2);
        drawOrbit(cx, cy, radius * 0.92, 0.52, -rotationY * 1.6 + 2);

        ctx.lineWidth = 0.8;
        for (const [a, b] of edges) {
            const na = nodes[a];
            const nb = nodes[b];
            const depth = (na.depth + nb.depth) / 2;
            ctx.strokeStyle = `rgba(${er},${eg},${eb},${edgeBase + depth * edgeDepth})`;
            ctx.beginPath();
            ctx.moveTo(na.sx, na.sy);
            ctx.lineTo(nb.sx, nb.sy);
            ctx.stroke();
        }

        for (const node of nodes) {
            const alpha = 0.18 + node.depth * 0.75;
            const size = (node.hub ? 2.1 : 1.15) * node.scale;
            const [nr, ng, nb] = node.hub ? theme.hub : theme.node;
            ctx.fillStyle = `rgba(${nr},${ng},${nb},${node.hub ? alpha : alpha * 0.85})`;
            ctx.beginPath();
            ctx.arc(node.sx, node.sy, size, 0, Math.PI * 2);
            ctx.fill();

            if (node.flash > 0.01) {
                const ring = (node.hub ? 18 : 10) * node.scale * (1.4 - node.flash * 0.4);
                ctx.globalAlpha = node.flash * (0.4 + node.depth * 0.6);
                ctx.drawImage(theme.glow, node.sx - ring, node.sy - ring, ring * 2, ring * 2);
                ctx.globalAlpha = 1;
                node.flash *= Math.pow(0.94, delta);
            }
        }

        for (const pulse of pulses) {
            const from = nodes[pulse.from];
            const to = nodes[pulse.to];
            const x = from.sx + (to.sx - from.sx) * pulse.t;
            const y = from.sy + (to.sy - from.sy) * pulse.t;
            const tail = Math.max(0, pulse.t - 0.35);
            const tx = from.sx + (to.sx - from.sx) * tail;
            const ty = from.sy + (to.sy - from.sy) * tail;
            const depth = from.depth + (to.depth - from.depth) * pulse.t;
            const [r, g, b] = theme.pulses[pulse.colorIndex];

            const trail = ctx.createLinearGradient(tx, ty, x, y);
            trail.addColorStop(0, `rgba(${r},${g},${b},0)`);
            trail.addColorStop(1, `rgba(${r},${g},${b},${0.25 + depth * 0.65})`);
            ctx.strokeStyle = trail;
            ctx.lineWidth = 1.6;
            ctx.beginPath();
            ctx.moveTo(tx, ty);
            ctx.lineTo(x, y);
            ctx.stroke();

            const size = 7 + depth * 9;
            ctx.globalAlpha = 0.35 + depth * 0.65;
            ctx.drawImage(theme.glow, x - size, y - size, size * 2, size * 2);
            ctx.globalAlpha = 1;

            pulse.t += pulse.speed * delta;
            if (pulse.t >= 1) {
                to.flash = 1;
                const next = adjacency[pulse.to].filter((n) => n !== pulse.from);
                pulse.prev = pulse.from;
                pulse.from = pulse.to;
                pulse.to = next.length ? next[Math.floor(Math.random() * next.length)] : pulse.prev;
                pulse.t = 0;
            }
        }
    };

    const loop = (time) => {
        frame = window.requestAnimationFrame(loop);
        if (!visible || document.hidden) {
            lastTime = time;
            return;
        }
        const delta = lastTime ? Math.min((time - lastTime) / 16.67, 3) : 1;
        lastTime = time;
        rotationY += 0.0016 * delta;
        tiltX += (targetTiltX - tiltX) * 0.04;
        tiltY += (targetTiltY - tiltY) * 0.04;
        draw(delta);
    };

    const onPointerMove = (event) => {
        const rect = canvas.getBoundingClientRect();
        const nx = (event.clientX - rect.left) / rect.width - 0.5;
        const ny = (event.clientY - rect.top) / rect.height - 0.5;
        targetTiltY = nx * 0.5;
        targetTiltX = 0.32 + ny * 0.35;
    };

    const resizeObserver = new ResizeObserver(resize);
    resizeObserver.observe(canvas);

    const intersectionObserver = new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting;
    });
    intersectionObserver.observe(canvas);

    const themeObserver = new MutationObserver(() => {
        if (reduceMotion) {
            draw(0);
        }
    });
    themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });

    resize();

    if (!reduceMotion) {
        frame = window.requestAnimationFrame(loop);
        if (opts.interactive) {
            window.addEventListener('pointermove', onPointerMove, { passive: true });
        }
    }

    return () => {
        window.cancelAnimationFrame(frame);
        resizeObserver.disconnect();
        intersectionObserver.disconnect();
        themeObserver.disconnect();
        window.removeEventListener('pointermove', onPointerMove);
    };
}
