// SPDX-License-Identifier: AGPL-3.0-or-later
import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'
import { ref } from 'vue'

export interface Message { kind: string, body: string }
export interface Entry {
	listId: string
	name: string
	archived: boolean
	deadline: string | null
	locked: boolean
	me: { myLetter: string | null, theirName: string | null, theirLetter: string | null, santaChat: Message[] | null, childChat: Message[] | null } | null
	pairs: { giver: string, receiver: string, letter: string | null, chat: Message[] }[] | null
}

export const apiUrl = (path = '') => generateOcsUrl('apps/secret_santa/api/v1/exchange' + path)
export const entries = ref<Entry[]>([])
export const failed = ref(false)

export async function loadExchange() {
	try {
		entries.value = (await axios.get(apiUrl())).data.ocs.data
		failed.value = false
	} catch {
		failed.value = true
	}
}
