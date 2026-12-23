# Vendored browser libraries

These files are self-hosted so the portal does not depend on a third-party CDN at runtime.

- `qrcode.min.js` — qrcodejs 1.0.0 by davidshimjs, MIT License.
  Source: https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js
  Patched locally: corrected the version-15 High error-correction RS block entry
  (`[11,36,12]` -> `[11,36,12,7,37,13]`), which otherwise throws "code length
  overflow" for long verification URLs and leaves the certificate QR blank.
  SHA-256: `69b1d386a5179240e29cb034f83cc3d62773e46256d7fbcb64d4b8956271de23`
- `html5-qrcode.min.js` — html5-qrcode 2.3.8 by mebjas, Apache License 2.0.
  Source: https://cdnjs.cloudflare.com/ajax/libs/html5-qrcode/2.3.8/html5-qrcode.min.js
  SHA-256: `660b12437b1d747e3e68b8be0685c08cb728140110ad213f167b14b66f8b1d8e`
