/* HEXAGON: QR code maker for partner counters. Byte mode, error correction level M, versions 1 to 10. No libraries. */
(function (w) {
  'use strict';

  // Error correction level M, indexed by version (0 unused).
  var ECC_PER_BLOCK = [0, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26];
  var NUM_BLOCKS = [0, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5];
  var FORMAT_M = 0; // Format bits for level M.

  function rawModules(ver) {
    var n = (16 * ver + 128) * ver + 64;
    if (ver >= 2) {
      var align = Math.floor(ver / 7) + 2;
      n -= (25 * align - 10) * align - 55;
      if (ver >= 7) { n -= 36; }
    }
    return n;
  }

  function dataCodewords(ver) {
    return Math.floor(rawModules(ver) / 8) - ECC_PER_BLOCK[ver] * NUM_BLOCKS[ver];
  }

  /* ---------- Reed-Solomon over GF(256), polynomial 0x11D ---------- */
  function gfMul(x, y) {
    var z = 0;
    for (var i = 7; i >= 0; i--) {
      z = (z << 1) ^ ((z >>> 7) * 0x11d);
      z ^= ((y >>> i) & 1) * x;
    }
    return z & 0xff;
  }

  function rsDivisor(degree) {
    var res = [];
    for (var i = 0; i < degree - 1; i++) { res.push(0); }
    res.push(1);
    var root = 1;
    for (i = 0; i < degree; i++) {
      for (var j = 0; j < res.length; j++) {
        res[j] = gfMul(res[j], root);
        if (j + 1 < res.length) { res[j] ^= res[j + 1]; }
      }
      root = gfMul(root, 0x02);
    }
    return res;
  }

  function rsRemainder(data, divisor) {
    var res = divisor.map(function () { return 0; });
    data.forEach(function (b) {
      var factor = b ^ res.shift();
      res.push(0);
      divisor.forEach(function (coef, i) { res[i] ^= gfMul(coef, factor); });
    });
    return res;
  }

  /* ---------- Data: byte mode, terminator, padding ---------- */
  function utf8(text) {
    var out = [];
    var s = unescape(encodeURIComponent(text));
    for (var i = 0; i < s.length; i++) { out.push(s.charCodeAt(i)); }
    return out;
  }

  function encodeData(bytes, ver) {
    var bits = [];
    var put = function (val, len) { for (var i = len - 1; i >= 0; i--) { bits.push((val >>> i) & 1); } };
    put(4, 4); // Byte mode.
    put(bytes.length, ver <= 9 ? 8 : 16);
    bytes.forEach(function (b) { put(b, 8); });
    var cap = dataCodewords(ver) * 8;
    put(0, Math.min(4, cap - bits.length));
    put(0, (8 - bits.length % 8) % 8);
    for (var pad = 0xec; bits.length < cap; pad ^= 0xec ^ 0x11) { put(pad, 8); }
    var out = [];
    for (var i = 0; i < bits.length; i += 8) {
      var v = 0;
      for (var j = 0; j < 8; j++) { v = (v << 1) | bits[i + j]; }
      out.push(v);
    }
    return out;
  }

  function addEcc(data, ver) {
    var blocks = NUM_BLOCKS[ver];
    var eccLen = ECC_PER_BLOCK[ver];
    var raw = Math.floor(rawModules(ver) / 8);
    var shortBlocks = blocks - raw % blocks;
    var shortLen = Math.floor(raw / blocks);
    var div = rsDivisor(eccLen);
    var all = [];
    for (var i = 0, k = 0; i < blocks; i++) {
      var dat = data.slice(k, k + shortLen - eccLen + (i < shortBlocks ? 0 : 1));
      k += dat.length;
      var ecc = rsRemainder(dat, div);
      if (i < shortBlocks) { dat.push(0); }
      all.push(dat.concat(ecc));
    }
    var out = [];
    for (i = 0; i < all[0].length; i++) {
      for (var j = 0; j < all.length; j++) {
        if (i !== shortLen - eccLen || j >= shortBlocks) { out.push(all[j][i]); }
      }
    }
    return out;
  }

  /* ---------- Matrix ---------- */
  function Matrix(ver) {
    this.ver = ver;
    this.size = ver * 4 + 17;
    this.m = [];
    this.fn = [];
    for (var y = 0; y < this.size; y++) {
      this.m.push(new Array(this.size).fill(false));
      this.fn.push(new Array(this.size).fill(false));
    }
  }

  Matrix.prototype.set = function (x, y, dark) {
    this.m[y][x] = dark;
    this.fn[y][x] = true;
  };

  Matrix.prototype.alignPositions = function () {
    var ver = this.ver;
    if (ver === 1) { return []; }
    var n = Math.floor(ver / 7) + 2;
    var step = Math.ceil((ver * 4 + 4) / (n * 2 - 2)) * 2;
    var res = [6];
    for (var pos = this.size - 7; res.length < n; pos -= step) { res.splice(1, 0, pos); }
    return res;
  };

  Matrix.prototype.drawFunctions = function () {
    var size = this.size;
    var self = this;
    for (var i = 0; i < size; i++) {
      this.set(6, i, i % 2 === 0);
      this.set(i, 6, i % 2 === 0);
    }
    [[3, 3], [size - 4, 3], [3, size - 4]].forEach(function (c) {
      for (var dy = -4; dy <= 4; dy++) {
        for (var dx = -4; dx <= 4; dx++) {
          var d = Math.max(Math.abs(dx), Math.abs(dy));
          var x = c[0] + dx;
          var y = c[1] + dy;
          if (x >= 0 && x < size && y >= 0 && y < size) { self.set(x, y, d !== 2 && d !== 4); }
        }
      }
    });
    var al = this.alignPositions();
    var last = al.length - 1;
    al.forEach(function (ay, i) {
      al.forEach(function (ax, j) {
        if ((i === 0 && j === 0) || (i === 0 && j === last) || (i === last && j === 0)) { return; }
        for (var dy = -2; dy <= 2; dy++) {
          for (var dx = -2; dx <= 2; dx++) { self.set(ax + dx, ay + dy, Math.max(Math.abs(dx), Math.abs(dy)) !== 1); }
        }
      });
    });
    this.drawFormat(0);
    if (this.ver >= 7) {
      var rem = this.ver;
      for (i = 0; i < 12; i++) { rem = (rem << 1) ^ ((rem >>> 11) * 0x1f25); }
      var bits = (this.ver << 12) | rem;
      for (i = 0; i < 18; i++) {
        var bit = ((bits >>> i) & 1) === 1;
        var a = size - 11 + i % 3;
        var b = Math.floor(i / 3);
        this.set(a, b, bit);
        this.set(b, a, bit);
      }
    }
  };

  Matrix.prototype.drawFormat = function (mask) {
    var size = this.size;
    var data = (FORMAT_M << 3) | mask;
    var rem = data;
    for (var i = 0; i < 10; i++) { rem = (rem << 1) ^ ((rem >>> 9) * 0x537); }
    var bits = ((data << 10) | rem) ^ 0x5412;
    var bit = function (n) { return ((bits >>> n) & 1) === 1; };
    for (i = 0; i <= 5; i++) { this.set(8, i, bit(i)); }
    this.set(8, 7, bit(6));
    this.set(8, 8, bit(7));
    this.set(7, 8, bit(8));
    for (i = 9; i < 15; i++) { this.set(14 - i, 8, bit(i)); }
    for (i = 0; i < 8; i++) { this.set(size - 1 - i, 8, bit(i)); }
    for (i = 8; i < 15; i++) { this.set(8, size - 15 + i, bit(i)); }
    this.set(8, size - 8, true);
    return bits;
  };

  Matrix.prototype.drawCodewords = function (data) {
    var size = this.size;
    var i = 0;
    for (var right = size - 1; right >= 1; right -= 2) {
      if (right === 6) { right = 5; }
      for (var vert = 0; vert < size; vert++) {
        for (var j = 0; j < 2; j++) {
          var x = right - j;
          var up = ((right + 1) & 2) === 0;
          var y = up ? size - 1 - vert : vert;
          if (!this.fn[y][x] && i < data.length * 8) {
            this.m[y][x] = ((data[i >>> 3] >>> (7 - (i & 7))) & 1) === 1;
            i++;
          }
        }
      }
    }
  };

  function maskHit(mask, x, y) {
    switch (mask) {
      case 0: return (x + y) % 2 === 0;
      case 1: return y % 2 === 0;
      case 2: return x % 3 === 0;
      case 3: return (x + y) % 3 === 0;
      case 4: return (Math.floor(x / 3) + Math.floor(y / 2)) % 2 === 0;
      case 5: return x * y % 2 + x * y % 3 === 0;
      case 6: return (x * y % 2 + x * y % 3) % 2 === 0;
      default: return ((x + y) % 2 + x * y % 3) % 2 === 0;
    }
  }

  Matrix.prototype.applyMask = function (mask) {
    for (var y = 0; y < this.size; y++) {
      for (var x = 0; x < this.size; x++) {
        if (!this.fn[y][x] && maskHit(mask, x, y)) { this.m[y][x] = !this.m[y][x]; }
      }
    }
  };

  /** Penalty score (runs, 2x2 blocks, finder-like patterns, dark balance); the lowest mask wins. */
  Matrix.prototype.penalty = function () {
    var size = this.size;
    var m = this.m;
    var score = 0;
    var line = function (get) {
      var s = 0;
      var run = 1;
      for (var i = 1; i < size; i++) {
        if (get(i) === get(i - 1)) {
          run++;
          if (run === 5) { s += 3; } else if (run > 5) { s++; }
        } else { run = 1; }
      }
      var seq = [];
      for (i = 0; i < size; i++) { seq.push(get(i) ? 1 : 0); }
      var str = seq.join('');
      var pats = ['10111010000', '00001011101'];
      pats.forEach(function (p) {
        for (var k = str.indexOf(p); k > -1; k = str.indexOf(p, k + 1)) { s += 40; }
      });
      return s;
    };
    for (var y = 0; y < size; y++) { score += line(function (i) { return m[y][i]; }); }
    for (var x = 0; x < size; x++) { score += line(function (i) { return m[i][x]; }); }
    var dark = 0;
    for (y = 0; y < size; y++) {
      for (x = 0; x < size; x++) {
        if (m[y][x]) { dark++; }
        if (y < size - 1 && x < size - 1 && m[y][x] === m[y][x + 1] && m[y][x] === m[y + 1][x] && m[y][x] === m[y + 1][x + 1]) { score += 3; }
      }
    }
    var total = size * size;
    score += Math.floor(Math.abs(dark * 20 - total * 10) / total) * 10;
    return score;
  };

  /** Builds the module grid for a text. Returns { size, modules } where modules[y][x] is true for dark. */
  function make(text) {
    var bytes = utf8(text);
    var ver = 1;
    while (ver <= 10 && (4 + (ver <= 9 ? 8 : 16) + bytes.length * 8) > dataCodewords(ver) * 8) { ver++; }
    if (ver > 10) { throw new Error('Text too long for a QR code here.'); }
    var codewords = addEcc(encodeData(bytes, ver), ver);
    var best = null;
    var bestScore = Infinity;
    for (var mask = 0; mask < 8; mask++) {
      var mx = new Matrix(ver);
      mx.drawFunctions();
      mx.drawCodewords(codewords);
      mx.applyMask(mask);
      mx.drawFormat(mask);
      var sc = mx.penalty();
      if (sc < bestScore) { bestScore = sc; best = mx; }
    }
    return { size: best.size, modules: best.m, version: ver };
  }

  /** An SVG string of the QR code with a 4-module quiet zone. */
  function svg(text, opts) {
    opts = opts || {};
    var q = make(text);
    var pad = 4;
    var dim = q.size + pad * 2;
    var d = '';
    for (var y = 0; y < q.size; y++) {
      for (var x = 0; x < q.size; x++) {
        if (q.modules[y][x]) { d += 'M' + (x + pad) + ' ' + (y + pad) + 'h1v1h-1z'; }
      }
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + dim + ' ' + dim + '" shape-rendering="crispEdges"' + (opts.label ? ' role="img" aria-label="' + opts.label.replace(/"/g, '&quot;') + '"' : ' aria-hidden="true"') + '>' +
      '<rect width="' + dim + '" height="' + dim + '" fill="#ffffff"/><path d="' + d + '" fill="#0a0b0d"/></svg>';
  }

  w.HXQR = { make: make, svg: svg, _test: { gfMul: gfMul, rsDivisor: rsDivisor, rsRemainder: rsRemainder, Matrix: Matrix, encodeData: encodeData, addEcc: addEcc, dataCodewords: dataCodewords } };
})(window);
