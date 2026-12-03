/**
 * SHA-256 of an ArrayBuffer.
 *
 * Uses the browser's native implementation when it exists. crypto.subtle is only
 * available in secure contexts (HTTPS or localhost), and plenty of WordPress admins
 * are served over plain HTTP, so a pure JavaScript implementation backs it up.
 */
(function (w) {
	'use strict';

	var OM = (w.OM = w.OM || {});

	var K = new Uint32Array([
		0x428a2f98, 0x71374491, 0xb5c0fbcf, 0xe9b5dba5, 0x3956c25b, 0x59f111f1, 0x923f82a4, 0xab1c5ed5,
		0xd807aa98, 0x12835b01, 0x243185be, 0x550c7dc3, 0x72be5d74, 0x80deb1fe, 0x9bdc06a7, 0xc19bf174,
		0xe49b69c1, 0xefbe4786, 0x0fc19dc6, 0x240ca1cc, 0x2de92c6f, 0x4a7484aa, 0x5cb0a9dc, 0x76f988da,
		0x983e5152, 0xa831c66d, 0xb00327c8, 0xbf597fc7, 0xc6e00bf3, 0xd5a79147, 0x06ca6351, 0x14292967,
		0x27b70a85, 0x2e1b2138, 0x4d2c6dfc, 0x53380d13, 0x650a7354, 0x766a0abb, 0x81c2c92e, 0x92722c85,
		0xa2bfe8a1, 0xa81a664b, 0xc24b8b70, 0xc76c51a3, 0xd192e819, 0xd6990624, 0xf40e3585, 0x106aa070,
		0x19a4c116, 0x1e376c08, 0x2748774c, 0x34b0bcb5, 0x391c0cb3, 0x4ed8aa4a, 0x5b9cca4f, 0x682e6ff3,
		0x748f82ee, 0x78a5636f, 0x84c87814, 0x8cc70208, 0x90befffa, 0xa4506ceb, 0xbef9a3f7, 0xc67178f2
	]);

	function block(H, w64) {
		var i, a, b, c, d, e, f, g, h, s0, s1, t1, t2;

		for (i = 16; i < 64; i++) {
			a = w64[i - 15];
			b = w64[i - 2];
			s0 = ((a >>> 7) | (a << 25)) ^ ((a >>> 18) | (a << 14)) ^ (a >>> 3);
			s1 = ((b >>> 17) | (b << 15)) ^ ((b >>> 19) | (b << 13)) ^ (b >>> 10);
			w64[i] = (w64[i - 16] + s0 + w64[i - 7] + s1) | 0;
		}

		a = H[0]; b = H[1]; c = H[2]; d = H[3]; e = H[4]; f = H[5]; g = H[6]; h = H[7];

		for (i = 0; i < 64; i++) {
			s1 = ((e >>> 6) | (e << 26)) ^ ((e >>> 11) | (e << 21)) ^ ((e >>> 25) | (e << 7));
			t1 = (h + s1 + ((e & f) ^ (~e & g)) + K[i] + w64[i]) | 0;
			s0 = ((a >>> 2) | (a << 30)) ^ ((a >>> 13) | (a << 19)) ^ ((a >>> 22) | (a << 10));
			t2 = (s0 + ((a & b) ^ (a & c) ^ (b & c))) | 0;
			h = g; g = f; f = e; e = (d + t1) | 0; d = c; c = b; b = a; a = (t1 + t2) | 0;
		}

		H[0] = (H[0] + a) | 0; H[1] = (H[1] + b) | 0; H[2] = (H[2] + c) | 0; H[3] = (H[3] + d) | 0;
		H[4] = (H[4] + e) | 0; H[5] = (H[5] + f) | 0; H[6] = (H[6] + g) | 0; H[7] = (H[7] + h) | 0;
	}

	function toHex(words) {
		var out = '';
		for (var i = 0; i < words.length; i++) {
			out += ('00000000' + (words[i] >>> 0).toString(16)).slice(-8);
		}
		return out;
	}

	/**
	 * @param {Uint8Array} bytes
	 * @return {string} Lower-case hex digest.
	 */
	function sha256Js(bytes) {
		var H = new Uint32Array([0x6a09e667, 0xbb67ae85, 0x3c6ef372, 0xa54ff53a, 0x510e527f, 0x9b05688c, 0x1f83d9ab, 0x5be0cd19]);
		var w64 = new Uint32Array(64);
		var view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
		var full = bytes.length - (bytes.length % 64);
		var off, i;

		for (off = 0; off < full; off += 64) {
			for (i = 0; i < 16; i++) {
				w64[i] = view.getUint32(off + i * 4);
			}
			block(H, w64);
		}

		// The final partial block plus the 0x80 marker and the 64-bit bit length.
		var rest = bytes.length - full;
		var tail = new Uint8Array(rest + 9 <= 64 ? 64 : 128);
		tail.set(bytes.subarray(full));
		tail[rest] = 0x80;

		var tailView = new DataView(tail.buffer);
		var bits = bytes.length * 8;
		tailView.setUint32(tail.length - 8, Math.floor(bits / 4294967296));
		tailView.setUint32(tail.length - 4, bits >>> 0);

		for (off = 0; off < tail.length; off += 64) {
			for (i = 0; i < 16; i++) {
				w64[i] = tailView.getUint32(off + i * 4);
			}
			block(H, w64);
		}

		return toHex(H);
	}

	function hexFromBuffer(buffer) {
		var bytes = new Uint8Array(buffer);
		var out = '';
		for (var i = 0; i < bytes.length; i++) {
			out += ('0' + bytes[i].toString(16)).slice(-2);
		}
		return out;
	}

	/**
	 * @param {ArrayBuffer} buffer
	 * @return {Promise<string>}
	 */
	function sha256Hex(buffer) {
		if (w.crypto && w.crypto.subtle && w.isSecureContext !== false) {
			return w.crypto.subtle.digest('SHA-256', buffer).then(hexFromBuffer, function () {
				return sha256Js(new Uint8Array(buffer));
			});
		}

		return Promise.resolve(sha256Js(new Uint8Array(buffer)));
	}

	OM.hash = { sha256Hex: sha256Hex, sha256Js: sha256Js };

	if (typeof module !== 'undefined' && module.exports) {
		module.exports = OM.hash;
	}
})(typeof window !== 'undefined' ? window : globalThis);
