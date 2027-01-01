/**
 * Regenerates the screenshots in this directory from demo.php.
 *
 *   node docs/screenshots/capture.mjs
 *
 * Needs `composer install` first. Starts the demo server and headless Chrome,
 * takes every shot at once in its own tab, and stops both when done. No npm
 * dependencies (Node 22+). Set CHROME to use a different Chrome binary.
 */
import { spawn } from 'node:child_process'
import { mkdtempSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { setTimeout as sleep } from 'node:timers/promises'

const HERE = import.meta.dirname
const CHROME = process.env.CHROME || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'
const DEBUG_PORT = 9400 + (process.pid % 500)
const DOCS = 'http://localhost:8123/docs'
const DESKTOP = { width: 1440, height: 900, deviceScaleFactor: 2, mobile: false }
const PHONE = { width: 390, height: 844, deviceScaleFactor: 2, mobile: true }

// An operation is addressed by method and path, a schema by component name.
const op = (method, path) => `op_${method}__${path}`

const SHOTS = [
  { name: 'overview', theme: 'dark', ready: '.axw-stats' },
  { name: 'endpoint-dark', theme: 'dark', hash: op('post', '/api/orders'), ready: '.ax-op-path' },
  { name: 'endpoint-light', theme: 'light', hash: op('post', '/api/orders'), ready: '.ax-op-path' },
  { name: 'schema', theme: 'dark', hash: 'schema_Book', ready: '#axui-content h1' },
  {
    name: 'search',
    theme: 'dark',
    hash: op('get', '/api/books'),
    ready: '.ax-op-path',
    act: `document.getElementById('apex-palette-btn').click();
      await new Promise(r => setTimeout(r, 300));
      const input = document.getElementById('apex-palette-input');
      input.value = 'order';
      input.dispatchEvent(new Event('input'));`,
  },
  {
    name: 'try-it-out',
    theme: 'dark',
    hash: op('get', '/api/books/{id}'),
    ready: '#axi-send',
    act: `document.getElementById('axi-p-id').value = '42';
      document.getElementById('axi-send').click();
      await new Promise(r => setTimeout(r, 1000));
      document.querySelector('.ax-try-section').scrollIntoView({ block: 'start' });`,
  },
  { name: 'mobile', theme: 'dark', hash: op('post', '/api/orders'), ready: '.ax-op-path', viewport: PHONE },
]

const profile = mkdtempSync(join(tmpdir(), 'apexdocs-shots-'))
const server = spawn('php', ['-S', 'localhost:8123', join(HERE, 'demo.php')], { stdio: 'ignore' })
const chrome = spawn(CHROME, [
  '--headless=new',
  `--remote-debugging-port=${DEBUG_PORT}`,
  '--no-first-run',
  '--hide-scrollbars',
  `--user-data-dir=${profile}`,
  'about:blank',
], { stdio: 'ignore' })

async function until(label, probe) {
  let last
  for (let i = 0; i < 80; i++) {
    try {
      const value = await probe()
      if (value) return value
    } catch (error) { last = error /* not up yet */ }
    await sleep(100)
  }
  throw new Error(`Timed out waiting for ${label}`, { cause: last })
}

/** Opens a tab and returns its CDP `send` and an async-body `evaluate`. */
async function openTab() {
  const { webSocketDebuggerUrl } = await (await fetch(`http://127.0.0.1:${DEBUG_PORT}/json/new?about:blank`, { method: 'PUT' })).json()
  const ws = new WebSocket(webSocketDebuggerUrl)
  await new Promise((resolve, reject) => {
    ws.addEventListener('open', resolve, { once: true })
    ws.addEventListener('error', reject, { once: true })
  })

  let nextId = 1
  const pending = new Map()
  ws.addEventListener('message', (event) => {
    const msg = JSON.parse(event.data)
    const call = pending.get(msg.id)
    if (!call) return
    pending.delete(msg.id)
    msg.error ? call.reject(new Error(JSON.stringify(msg.error))) : call.resolve(msg.result)
  })
  const send = (method, params = {}) => new Promise((resolve, reject) => {
    pending.set(nextId, { resolve, reject })
    ws.send(JSON.stringify({ id: nextId++, method, params }))
  })
  const evaluate = async (body) => {
    const { result, exceptionDetails } = await send('Runtime.evaluate', {
      expression: `(async () => { ${body} })()`,
      returnByValue: true,
      awaitPromise: true,
    })
    if (exceptionDetails) throw new Error(exceptionDetails.exception?.description || exceptionDetails.text)
    return result.value
  }

  return { ws, send, evaluate }
}

async function capture(shot) {
  const { ws, send, evaluate } = await openTab()
  await send('Emulation.setDeviceMetricsOverride', shot.viewport ?? DESKTOP)
  await send('Page.navigate', { url: `${DOCS}?theme=${shot.theme}${shot.hash ? `#${shot.hash}` : ''}` })
  await until(`${shot.name} (${shot.ready})`, () => evaluate(`return !!document.querySelector(${JSON.stringify(shot.ready)})`))
  if (shot.act) await evaluate(shot.act)
  await sleep(600)
  const { data } = await send('Page.captureScreenshot', { format: 'png' })
  writeFileSync(join(HERE, `${shot.name}.png`), Buffer.from(data, 'base64'))
  console.log(`${shot.name}.png`)
  ws.close()
}

async function main() {
  // PHP answers 200 even for a fatal error, so insist on a real spec.
  const serverUp = until('the demo server', async () => {
    const body = await (await fetch(`${DOCS}/spec.json`)).text()
    if (!body.startsWith('{')) throw new Error(`demo.php did not return a spec: ${body.slice(0, 400)}`)
    return true
  })
  const chromeUp = until('Chrome', async () => (await fetch(`http://127.0.0.1:${DEBUG_PORT}/json/version`)).ok)
  await Promise.all([serverUp, chromeUp])
  await Promise.all(SHOTS.map(capture))
}

try {
  await main()
} finally {
  server.kill()
  const closed = new Promise((resolve) => chrome.once('exit', resolve))
  chrome.kill()
  await closed
  rmSync(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 200 })
}
