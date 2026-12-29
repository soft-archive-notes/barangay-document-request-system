(() => {
  const bar = document.querySelector("[data-accessibility-controls]");
  if (!bar) return;

  const output = bar.querySelector("[data-text-size-value]");
  const min = 0.9;
  const max = 1.2;
  const step = 0.1;
  let scale = 1;

  try {
    const saved = Number(localStorage.getItem("clearance-text-scale"));
    if (Number.isFinite(saved) && saved >= min && saved <= max) scale = saved;
  } catch (_error) {}

  const applyScale = () => {
    document.documentElement.style.zoom = String(scale);
    if (output) output.textContent = Math.round(scale * 100) + "%";
    try {
      localStorage.setItem("clearance-text-scale", String(scale));
    } catch (_error) {}
  };

  bar.addEventListener("click", event => {
    const button = event.target.closest("button[data-scale]");
    if (!button) return;
    scale = Math.min(max, Math.max(min, scale + Number(button.dataset.scale) * step));
    scale = Math.round(scale * 10) / 10;
    applyScale();
  });

  applyScale();
})();
