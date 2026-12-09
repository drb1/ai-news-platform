// Keep the Devanagari face available even on systems without native glyphs.
// Latin fallback is preferable to a late font swap and headline reflow.
const fs = require('node:fs');
const path = 'public/build/public-reader.css';
const css = fs.readFileSync(path,'utf8');
fs.writeFileSync(path, css.replace(/@font-face\{[^}]*\}/g, face => face.includes('Noto Sans') && !face.includes('Devanagari') ? face.replace(/font-display:swap/g,'font-display:optional') : face));
