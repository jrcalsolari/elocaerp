import { useEffect, useRef } from 'react';

export default function CockpitVoiceOrb({ phase, level = 0 }) {
    const canvasRef = useRef(null);
    const frameRef = useRef(null);

    useEffect(() => {
        const canvas = canvasRef.current;
        if (!canvas) {
            return undefined;
        }

        const ctx = canvas.getContext('2d');
        const size = canvas.width;
        const center = size / 2;

        const draw = (time) => {
            ctx.clearRect(0, 0, size, size);

            const pulse = phase === 'thinking'
                ? 0.5 + Math.sin(time / 400) * 0.15
                : phase === 'listening' || phase === 'speaking'
                    ? 0.45 + Math.min(level * 2.5, 0.35)
                    : 0.4;

            const radius = center * pulse;

            const gradient = ctx.createRadialGradient(center, center, radius * 0.1, center, center, radius);
            gradient.addColorStop(0, 'rgba(167, 139, 250, 0.95)');
            gradient.addColorStop(0.45, 'rgba(99, 102, 241, 0.75)');
            gradient.addColorStop(1, 'rgba(30, 58, 138, 0.05)');

            ctx.beginPath();
            ctx.arc(center, center, radius, 0, Math.PI * 2);
            ctx.fillStyle = gradient;
            ctx.fill();

            ctx.beginPath();
            ctx.arc(center, center, radius * 0.55, 0, Math.PI * 2);
            ctx.strokeStyle = 'rgba(255,255,255,0.35)';
            ctx.lineWidth = 2;
            ctx.stroke();

            for (let ring = 0; ring < 3; ring += 1) {
                const ringRadius = radius + 12 + ring * 18 + Math.sin(time / 500 + ring) * 4;
                ctx.beginPath();
                ctx.arc(center, center, ringRadius, 0, Math.PI * 2);
                ctx.strokeStyle = `rgba(129, 140, 248, ${0.25 - ring * 0.06})`;
                ctx.lineWidth = 1.5;
                ctx.stroke();
            }

            frameRef.current = requestAnimationFrame(draw);
        };

        frameRef.current = requestAnimationFrame(draw);

        return () => {
            if (frameRef.current) {
                cancelAnimationFrame(frameRef.current);
            }
        };
    }, [phase, level]);

    return (
        <canvas
            ref={canvasRef}
            width={320}
            height={320}
            className="mx-auto block"
            aria-hidden
        />
    );
}
