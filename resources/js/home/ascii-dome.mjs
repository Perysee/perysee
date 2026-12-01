// The animated dome behind the Home band: one frame at time t, from the approved mockup. Decorative.
export function scene(t, W, H) {
  var ramp = ' .,-:;=+*#%@', L = ramp.length - 1, out = [], x, y;
  var mx = W * 0.79, my = H * 1.22, mr = H * 1.02, la = 0.5 + 0.12 * Math.sin(t * 0.01);
  for (y = 0; y < H; y++) {
    var row = '';
    for (x = 0; x < W; x++) {
      var dx = (x - mx) * 0.6, dy = y - my, d2 = (dx * dx + dy * dy) / (mr * mr), b = 0, star = -1;
      if (d2 < 1) {
        var nz = Math.sqrt(1 - d2), lam = (-dx / mr) * la + (-dy / mr) * 0.62 + nz * 0.6;
        b = 0.12 + 0.88 * Math.pow(Math.max(0, lam), 1.1);
      } else {
        b = 0.22 * Math.exp(-(Math.sqrt(d2) - 1) * 24);
        var h = Math.sin(x * 127.1 + y * 311.7) * 43758.5453;
        h -= Math.floor(h);
        if (h > 0.994) star = 0.5 + 0.5 * Math.sin(t * 0.15 + h * 900);
      }
      row += star >= 0 && b < 0.08 ? (star < 0.34 ? '.' : star < 0.67 ? '+' : '*') : ramp.charAt(b <= 0.05 ? 0 : Math.min(L, Math.round(b * L)));
    }
    out.push(row);
  }
  return out.join('\n');
  }
