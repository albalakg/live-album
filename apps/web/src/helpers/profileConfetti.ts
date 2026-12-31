type Particle = {
  x: number;
  y: number;
  vx: number;
  vy: number;
  g: number;
  r: number;
  vr: number;
  w: number;
  h: number;
  c: string;
  life: number;
};

const COLORS = ["#e0646e", "#d9a35a", "#c9a36a", "#2fbe6a", "#f3d9a8", "#161310", "#6551c7"];

export function burstProfileConfetti(origin?: { x: number; y: number }): void {
  if (typeof window === "undefined") return;
  if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;

  const canvas = document.createElement("canvas");
  canvas.setAttribute("aria-hidden", "true");
  canvas.style.cssText =
    "position:fixed;inset:0;width:100%;height:100%;pointer-events:none;z-index:90";
  document.body.appendChild(canvas);

  const ctx = canvas.getContext("2d");
  if (!ctx) {
    canvas.remove();
    return;
  }

  const resize = () => {
    canvas.width = window.innerWidth;
    canvas.height = window.innerHeight;
  };
  resize();

  const x = origin?.x ?? window.innerWidth / 2;
  const y = origin?.y ?? window.innerHeight / 3;
  const parts: Particle[] = [];

  for (let i = 0; i < 56; i += 1) {
    const angle = Math.random() * Math.PI * 2;
    const speed = 3.4 + Math.random() * 6.2;
    parts.push({
      x,
      y,
      vx: Math.cos(angle) * speed,
      vy: Math.sin(angle) * speed - 4.5,
      g: 0.2,
      r: Math.random() * 6.28,
      vr: (Math.random() - 0.5) * 0.28,
      w: 5 + Math.random() * 5,
      h: 3 + Math.random() * 3,
      c: COLORS[i % COLORS.length],
      life: 78 + Math.random() * 28,
    });
  }

  const tick = () => {
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    for (let i = parts.length - 1; i >= 0; i -= 1) {
      const p = parts[i];
      p.life -= 1;
      if (p.life <= 0) {
        parts.splice(i, 1);
        continue;
      }
      p.vy += p.g;
      p.x += p.vx;
      p.y += p.vy;
      p.vx *= 0.99;
      p.r += p.vr;
      ctx.save();
      ctx.globalAlpha = Math.min(1, p.life / 28);
      ctx.translate(p.x, p.y);
      ctx.rotate(p.r);
      ctx.fillStyle = p.c;
      ctx.fillRect(-p.w / 2, -p.h / 2, p.w, p.h);
      ctx.restore();
    }
    if (parts.length) {
      requestAnimationFrame(tick);
    } else {
      canvas.remove();
    }
  };

  requestAnimationFrame(tick);
}
