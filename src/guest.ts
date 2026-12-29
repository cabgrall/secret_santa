// SPDX-License-Identifier: AGPL-3.0-or-later
import type { Entry, Message } from './store/exchange.ts'

import axios from '@nextcloud/axios'
import { t } from '@nextcloud/l10n'
import { generateOcsUrl } from '@nextcloud/router'

const root = document.getElementById('ss-guest')!
const token = window.location.pathname.split('/').filter(Boolean).pop()!
const url = generateOcsUrl('apps/secret_santa/api/v1/guest/{token}', { token })
const plain = { escape: false, sanitize: false }

// only textContent is used, so letters can not inject HTML
function el(tag: string, text = '') {
	const node = root.appendChild(document.createElement(tag))
	node.textContent = text
	node.style.whiteSpace = 'pre-wrap'
	return node
}

function editor(kind: string, label: string, value: string, button: string) {
	const area = el('textarea') as HTMLTextAreaElement
	area.value = value
	area.maxLength = 4000
	area.rows = kind === 'letter' ? 10 : 3
	area.style.width = '100%'
	area.setAttribute('aria-label', label)
	const send = el('button', button) as HTMLButtonElement
	const status = el('p')
	send.onclick = async () => {
		if (!area.value.trim()) return
		send.disabled = true
		try {
			await axios.post(url, { kind, body: area.value })
			await load()
		} catch (e) {
			status.textContent = (e as { response?: { data?: { ocs?: { meta?: { message?: string } } } } }).response?.data?.ocs?.meta?.message ?? t('secret_santa', 'Could not send.')
			send.disabled = false
		}
	}
}

function chat(title: string, messages: Message[], mine: string, other: string, kind: string) {
	el('h3', title)
	for (const m of messages) el('p', `${m.kind === mine ? t('secret_santa', 'You') : other} : ${m.body}`)
}

async function load() {
	const entry: Entry | null = (await axios.get(url)).data.ocs.data.entry
	root.replaceChildren()
	const me = entry?.me
	if (!entry || !me) {
		el('p', t('secret_santa', 'The partners have not been drawn yet.'))
		return
	}
	el('h2', entry.archived ? t('secret_santa', '{name} - Archived', { name: entry.name }, plain) : entry.name)
	if (entry.deadline) el('p', t('secret_santa', 'Final date: {date}. Letters are locked 10 days before.', { date: new Date(entry.deadline).toLocaleDateString() }))
	el('h3', t('secret_santa', 'My letter to my Secret Santa'))
	if (entry.archived || entry.locked) el('p', me.myLetter ?? t('secret_santa', 'No letter yet.'))
	else editor('letter', t('secret_santa', 'My letter to my Secret Santa'), me.myLetter ?? '', t('secret_santa', 'Save'))
	const name = me.theirName
	if (name !== null) {
		el('h3', t('secret_santa', 'Letter from {name}', { name }, plain))
		el('p', me.theirLetter ?? t('secret_santa', 'No letter yet.'))
	}
	const chats: [Message[] | null, string, string, string, string][] = [
		[me.santaChat, t('secret_santa', 'Chat with my Secret Santa'), 'child', t('secret_santa', 'Secret Santa'), 'child'],
		[me.childChat, t('secret_santa', 'Chat with {name}', { name: name ?? '' }, plain), 'santa', name ?? '', 'santa'],
	]
	for (const [messages, title, mine, other, kind] of chats) {
		if (!messages) continue
		chat(title, messages, mine, other, kind)
		if (!entry.archived) editor(kind, title, '', t('secret_santa', 'Send'))
	}
}

load().catch(() => { root.textContent = t('secret_santa', 'This link is not valid anymore.') })
