import assert from 'node:assert/strict'
import test from 'node:test'
import { readFileSync } from 'node:fs'
import { resolveSeo } from '../src/utils/seo.js'

const origin = 'https://example.test'

test('home describes both proposals and yoga describes its wellness practices', () => {
  const home = resolveSeo('/', origin)
  assert.equal(home.robots, 'index, follow')
  for (const keyword of ['yoga', 'muebles led']) {
    assert.match(`${home.title} ${home.description}`.toLowerCase(), new RegExp(keyword))
  }
  const yoga = resolveSeo('/comenzar-yoga', origin)
  assert.equal(yoga.robots, 'index, follow')
  for (const keyword of ['yoga', 'constelaciones', 'cuencos']) {
    assert.match(`${yoga.title} ${yoga.description}`.toLowerCase(), new RegExp(keyword))
  }
  assert.doesNotMatch(yoga.description, /muebles LED/i)
})

test('the /yoga alias points its canonical URL to /comenzar-yoga', () => {
  assert.equal(resolveSeo('/yoga', origin).canonical, 'https://example.test/comenzar-yoga')
  assert.equal(resolveSeo('/comenzar-yoga', origin).canonical, 'https://example.test/comenzar-yoga')
})

test('the yoga landing has its own canonical URL and the sitemap excludes the program alias', () => {
  const landing = resolveSeo('/inicio-yoga', origin)
  assert.equal(landing.robots, 'index, follow')
  assert.equal(landing.canonical, 'https://example.test/inicio-yoga')
  assert.match(landing.title, /Yoga y bienestar/)
  const sitemap = readFileSync(new URL('../public/sitemap.xml', import.meta.url), 'utf8')
  for (const path of ['/inicio-yoga', '/comenzar-yoga']) {
    assert.ok(sitemap.includes(`https://untoquedeluz.com.ar${path}</loc>`), path)
  }
  assert.doesNotMatch(sitemap, /https:\/\/untoquedeluz\.com\.ar\/yoga<\/loc>/)
})

test('the furniture page is indexable with its own canonical URL and description', () => {
  const furniture = resolveSeo('/muebles-led/', origin)
  assert.equal(furniture.robots, 'index, follow')
  assert.equal(furniture.canonical, 'https://example.test/muebles-led')
  assert.match(furniture.title, /Muebles LED/)
  assert.match(furniture.description, /eventos/)
  assert.match(resolveSeo('/', origin).description, /muebles LED/)
})

test('Balance Fitboard has its own indexable page', () => {
  const balance = resolveSeo('/balance-fitboard', origin)
  assert.equal(balance.canonical, 'https://example.test/balance-fitboard')
  assert.equal(balance.robots, 'index, follow')
  assert.match(balance.title, /Balance Fitboard/)
  assert.match(readFileSync(new URL('../public/sitemap.xml', import.meta.url), 'utf8'), /\/balance-fitboard<\/loc>/)
})

test('holistic therapies retain their existing canonical URL and updated title', () => {
  const therapies = resolveSeo('/actividades', origin)
  assert.equal(therapies.canonical, 'https://example.test/actividades')
  assert.equal(therapies.robots, 'index, follow')
  assert.match(therapies.title, /Terapias Holísticas/)
})

test('private and unknown routes are not indexed', () => {
  assert.equal(resolveSeo('/adminReservas', origin).robots, 'noindex, nofollow')
  assert.equal(resolveSeo('/login', origin).robots, 'noindex, nofollow')
  assert.equal(resolveSeo('/perfil', origin).robots, 'noindex, nofollow')
})
