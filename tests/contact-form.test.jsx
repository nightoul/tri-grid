import { afterEach, describe, expect, test, vi } from 'vitest'
import { act } from 'react'
import { createRoot } from 'react-dom/client'
import { MemoryRouter } from 'react-router-dom'
import '../src/i18n/i18n.js'
import App from '../src/App.jsx'
import cs from '../src/i18n/locales/cs/translation.json'

// Kontaktní formulář na úvodní stránce posílá poptávku na send.php
// (fetch je tu nahrazený) a ukáže výsledek odeslání.
let root
let container

afterEach(() => {
  act(() => root.unmount())
  container.remove()
  vi.unstubAllGlobals()
})

async function renderHomepage() {
  container = document.createElement('div')
  document.body.appendChild(container)
  root = createRoot(container)
  await act(async () => {
    root.render(
      <MemoryRouter initialEntries={['/cs']}>
        <App />
      </MemoryRouter>,
    )
  })
  return container.querySelector('.contact-form')
}

async function fillAndSubmit(form) {
  form.querySelector('[name=name]').value = 'Jan Novák'
  form.querySelector('[name=email]').value = 'jan@example.cz'
  form.querySelector('[name=message]').value = 'Rekonstrukce elektroinstalace.'
  await act(async () => {
    form.requestSubmit()
  })
}

const status = (form) => form.querySelector('[role=status]').textContent

describe('kontaktní formulář', () => {
  test('odešle poptávku na send.php a poděkuje', async () => {
    const fetchMock = vi.fn().mockResolvedValue({ ok: true, json: async () => ({ ok: true }) })
    vi.stubGlobal('fetch', fetchMock)
    const form = await renderHomepage()

    await fillAndSubmit(form)

    const [url, options] = fetchMock.mock.calls[0]
    expect(url).toMatch(/send\.php$/)
    expect(options.method).toBe('POST')
    expect(options.body.get('email')).toBe('jan@example.cz')
    expect(options.body.get('lang')).toBe('cs')
    expect(options.body.get('website')).toBe('')
    expect(Number(options.body.get('elapsed'))).toBeGreaterThanOrEqual(0)
    expect(status(form)).toBe(cs.home.contact.form.sent)
    expect(form.querySelector('[name=name]').value).toBe('')
  })

  test('při chybě serveru ukáže chybovou hlášku a nechá vyplněná pole', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false, status: 502, json: async () => ({ ok: false, error: 'send' }) }))
    const form = await renderHomepage()

    await fillAndSubmit(form)

    expect(status(form)).toBe(cs.home.contact.form.error)
    expect(form.querySelector('[name=name]').value).toBe('Jan Novák')
  })
})
