import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { spawnSync } from 'node:child_process'
import { fileURLToPath } from 'node:url'
import test from 'node:test'

const read = path => readFileSync(new URL(`../${path}`, import.meta.url), 'utf8')
const imageUrl = '/imagenes-sitio/yoga/principal.jpg'

test('yoga backgrounds use the relocated public image, including on the yoga page', () => {
  const image = readFileSync(new URL('../public/imagenes-sitio/yoga/principal.jpg', import.meta.url))
  assert.deepEqual([...image.subarray(0, 3)], [0xff, 0xd8, 0xff])
  assert.ok(existsSync(new URL('../public/imagenes-sitio/muebles-led/.gitkeep', import.meta.url)))
  for (const [file, count] of [
    ['src/Styles/App.css', 2],
    ['src/Styles/YogaProgram.css', 1],
  ]) {
    const source = read(file)
    assert.equal(source.split(imageUrl).length - 1, count, file)
    assert.doesNotMatch(source, /\/img\/ActiYoga\.jpg/)
  }
  assert.doesNotMatch(read('src/pages/Inicio.jsx'), /ActiYoga\.jpg|imagenes-sitio\/yoga\/principal\.jpg/)
  assert.match(read('src/pages/YogaProgram.jsx'), /className="yoga-program-hero"/)
})

test('static image references resolve with exact case and legacy files are retained', () => {
  const expected = [
    'yoga/principal.jpg', 'yoga/Constelaciones4.jpg', 'yoga/CuencoAgua.png',
    'yoga/Cuencoterapia4.jpg', 'yoga/logo_yoga.png', 'muebles-led/logo_muebles_led.png',
    'balance-fitboard/logo_balance.jpg', 'balance-fitboard/pestania_menu.png',
    'compartidas/logo_principal.jpg', 'compartidas/logo_luz.jpg', 'compartidas/Logo-gota-de-Agua.jpg',
  ]
  for (const path of expected) assert.ok(existsSync(new URL(`../public/imagenes-sitio/${path}`, import.meta.url)), path)
  for (const file of [
    'src/pages/Inicio.jsx', 'src/pages/YogaInicio.jsx', 'src/pages/YogaProgram.jsx', 'src/pages/BalanceFitboard.jsx',
    'src/pages/Login.jsx', 'src/components/Navbar.jsx', 'src/components/RutaNovalida.jsx',
    'src/Styles/App.css', 'src/Styles/YogaInicio.css', 'src/Styles/YogaProgram.css',
    'index.html', 'public/sitemap.xml',
  ]) {
    const source = read(file)
    assert.doesNotMatch(source, /(?:^|["'(])\/(?:public\/)?img\//m, file)
    for (const [, path] of source.matchAll(/\/imagenes-sitio\/([^"' )]+)/g)) {
      assert.ok(expected.includes(path), `${file}: unexpected image path or casing ${path}`)
    }
  }
})

test('release separates initial images and documents safe deployment and cache', () => {
  const release = readFileSync(new URL('../../../deploy/build-release.ps1', import.meta.url), 'utf8')
  const guide = readFileSync(new URL('../../../CONTEXTO.md', import.meta.url), 'utf8')
  assert.match(release, /Copy-FrontendReleaseContent -Dist \$frontendDist/)
  assert.match(release, /New-ReleaseArchive -Source \$imagesPackage -Path \$imagesArchive/)
  assert.match(release, /Assert-ArchiveContainsNoPrivateFiles -Path \$imagesArchive/)
  for (const phrase of ['no extraer el ZIP de imágenes iniciales sobre archivos existentes', 'no migra ni preserva automáticamente', 'Ctrl+F5', 'no crea una galería']) {
    assert.ok(guide.includes(phrase), phrase)
  }
})

test('Windows release packaging preserves hosted images', { skip: process.platform !== 'win32' }, () => {
  const script = fileURLToPath(new URL('../../../deploy/test-frontend-package.ps1', import.meta.url))
  const result = spawnSync('powershell.exe', ['-NoProfile', '-NonInteractive', '-File', script], { encoding: 'utf8' })
  assert.equal(result.status, 0, `${result.stdout}\n${result.stderr}`)
})
