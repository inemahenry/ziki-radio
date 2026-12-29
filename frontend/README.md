# ZIKI Radio listener

The React app plays one continuous Icecast broadcast. The [Phase 8 broadcast guide](../docs/phase-8.md) covers the private PHP worker, server setup, live controls and recovery. Closing the listener or administrator page leaves the station running. Run the following commands in `frontend` with Node.js and npm installed.

| Command | Purpose |
| --- | --- |
| `npm ci` | Install the locked dependencies on a fresh checkout |
| `npm run dev` | Start Vite on localhost |
| `npm test` | Exercise the station parser, simulated player and spectrum using Node's test runner |
| `npm run test:live` | Check the React listener in jsdom against the running local station |
| `npm run test:reconnect` | Drop a local test listener socket and verify automatic MP3 reconnection and pause |
| `npm run lint` | Check the JavaScript and JSX with Oxlint |
| `npm run build` | Generate the production files under `dist/` |
| `npm run preview` | Test the built files locally |

The original diagnostic player remains at [/radio-test.html](http://localhost:5173/radio-test.html).

## Live connection

- On localhost, the browser reads [the MP3 stream](http://127.0.0.1:8000/live.mp3) and [Icecast status](http://127.0.0.1:8000/status-json.xsl) directly. It selects only the `/live.mp3` source, even when Icecast returns multiple mounts.
- A listener on another device uses same-origin `/radio/live.mp3` and `/radio/status-json.xsl` routes. Vite development and preview forward GET requests for these two paths to loopback. Vite retains its default local binding. No firewall or public access changes are needed for local tests on this PC.
- A separate static web server would need equivalent routes or a browser-accessible Icecast base URL configured at build time in `VITE_ICECAST_URL`. This is a public frontend setting. Keep credentials out of it. Cross-origin audio and status responses must allow the frontend origin.
- Play starts a listener connection. Pause cancels retries, releases the stream and discards buffered audio. The next play joins the live broadcast. Disconnected streams retry after 1, 2, 4, 8, 16 and then 30 seconds, with a 15-second timeout on a pending connection or buffering stall.
- Web Audio sends samples through an analyser and volume control to the speakers. The visualizer respects reduced motion. The native audio fallback keeps the static station artwork.
- The app polls `/api/station` every two seconds for the current track, artist, listener count and resolved queue. It falls back to Icecast if PHP is unavailable. A missing mount is offline. Failed checks show an unknown status and an unavailable count. Zero is valid. Without current metadata the player shows station branding. Up Next stays empty until a confirmed queue is available.

## Browser checks

Use desktop and narrow mobile viewports. Check keyboard access, the navigation drawer, the play button and the banner button. Confirm that only one playback connection opens per tab. Check mute, unmute, volume, pause and return to live. Simulate a network failure on just the test client to verify retries without stopping the broadcast.

## Visual assets

The layout follows the supplied `docs/ziki-design.webp.webp`. The waveform logo, interface icons and sidebar waves are local SVG artwork. Outfit is bundled from `@fontsource-variable/outfit` under the [SIL Open Font License](public/outfit-license.txt).

The following original images were created with the built-in image generation tool and encoded as JPEGs for the site. The supplied design served as the reference for the headphone and mixer photos.

<details>
<summary>Image generation prompts and saved paths</summary>

### `frontend/src/assets/studio.jpg`

Create a NEW original high-end photorealistic image for use as the full-bleed panoramic background of the main headphones panel of the supplied ZIKI Radio reference. Output only the studio photograph, with no layout, UI, player, type overlays, equalizer, album cover or borders. Match the scene, colors and composition inside that central large main image as closely as possible. Wide 2.25:1 landscape. On a dark radio studio desk, a pair of realistic matte black over-ear professional headphones lying on their side facing the viewer dominates the RIGHT half. Black leather padded band arches toward the upper center. The near round ear cup at x69%, y60% has a thin electric acid-lime ring and a small luminous lime soundwave brand like the reference, five slightly tilted rounded vertical strokes of different heights. Warm reflected light, studio luxury, real leather and metal detail. A small glowing red-orange vintage sign reading exactly “ON AIR” on the dark blurred wall near the upper right corner above the headphones. Out-of-focus green equipment lights near the middle of the background, a dark vinyl record reflecting lime on the tabletop to the left of the headphones. The left half has quiet nearly black negative space and very subtle dark studio textures, and the bottom fifth fades smoothly into near-black shadow to accommodate UI overlays added separately. Strong warm/cool contrast, soft grain, shallow focus. No people. No text except the physical ON AIR sign. Edge-to-edge photo, no graphics or UI.

### `frontend/src/assets/mixer.jpg`

Original editorial studio photograph of a premium black DJ mixing console lit in lime and purple, shot at tabletop height with shallow depth of field, as seen in the very bottom wide banner of the ZIKI Radio reference. Create ONLY that full-bleed background photo, no UI, no people, no overlays, no text, no graphics. Ultra-wide 3:1 composition. A sharply focused row of tactile black audio knobs and faders, small illuminated acid green pads, running horizontally across the middle and lower half of the shot, most interesting details in the right half and central third of the image height. Keep the left third dark and deep purple, with saturated magenta purple light on the central knobs, electric lime highlights at right with defocused big green bokeh squares above. Professional moody lighting, real textures, warm and atmospheric radio studio aesthetic, deep shadows and lots of negative space. No writing.

### `frontend/src/assets/microphone.jpg`

An original cinematic panoramic photograph for the full-bleed hero background of ZIKI, a modern radio station. Wide 2.25:1 landscape. Inside a high-end black broadcast studio at night, an iconic black cylindrical broadcast microphone with a finely textured dark foam windscreen on a physical articulated black metal boom arm coming in from the upper right. Hero product photography in crisp detail with vivid electric lime rim light and glints of white on the metal fittings. The mic fills the right third, center at 74% from the left and 45% from the top, angled diagonally down and left toward the viewer. Behind it, charcoal acoustic wall panels with vertical lime light strips, soft out-of-focus studio monitors with audio meters, scattered small warm LED bokeh and a sliver of a real mixing console with knobs and faders tracking along the bottom right. Dramatic depth of field and atmospheric, realistic, tactile lighting. Deep blacks, graphite, lime and chartreuse, rich contrast. The left 48% is very dark and quiet with subtle shadowy acoustic studio detail for website text to be overlaid later. No graphics or writing in the image, no type, no brand marks, no logos, no people, no watermark, no borders. Edge-to-edge studio photograph only.

</details>
