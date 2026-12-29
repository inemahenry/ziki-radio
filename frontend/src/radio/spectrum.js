export function drawSpectrum(analyser, data, bars) {
  analyser.getByteFrequencyData(data)
  for (let i = 0; i < bars.length; i++) {
    // Give the bass and midrange more width than the high frequencies.
    const bin = 1 + Math.floor((i / bars.length) ** 1.6 * data.length * 0.45)
    const strength = (data[bin] / 255) ** 2
    bars[i].style.transform = 'scaleY(' + (0.05 + 0.95 * strength) + ')'
  }
}
