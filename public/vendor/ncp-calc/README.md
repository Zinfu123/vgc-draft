# NCP VGC Damage Calculator engine (vendored)

Damage engine and data from the NCP VGC Damage Calculator
(https://github.com/nerd-of-now/NCP-VGC-Damage-Calculator, commit 5110905), MIT licensed (see LICENSE).
Files are copied unchanged from its `script_res/` folder and root (`jquery-3.1.1.min.js`), except:

- `host.html` and `adapter.js` are ours. The match prep calculator loads `host.html` in a hidden
  iframe so the engine's globals and jQuery stay out of the app, then calls `window.ncpCalculate()`.

To update: copy the same files from a newer commit, update the commit above, and check the
match prep calculator (Champions and Scarlet/Violet) still returns results.
