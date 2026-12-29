<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->
<script setup lang="ts">
import axios from '@nextcloud/axios'
import { t } from '@nextcloud/l10n'
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { apiUrl, entries, failed, loadExchange } from '../store/exchange.ts'
import { PLAIN_TEXT } from '../utils/l10n.ts'
import { getOcsErrorMessage } from '../utils/errors.ts'

const route = useRoute()
const entry = computed(() => entries.value.find((e) => e.listId === route.params.listId))
const page = computed(() => String(route.params.page ?? ''))
const me = computed(() => entry.value?.me)
const chat = computed(() => page.value === 'santa' ? me.value?.santaChat : page.value === 'child' ? me.value?.childChat : null)
const readOnly = computed(() => !!entry.value?.archived || (page.value === 'mine' && !!entry.value?.locked))
const text = ref('')
const error = ref('')
const saved = ref(false)
const busy = ref(false)

// only reset the text when another page is shown, not on every refresh
watch([() => route.fullPath, () => entry.value?.listId], () => {
	text.value = page.value === 'mine' ? me.value?.myLetter ?? '' : ''
	error.value = ''
	saved.value = false
}, { immediate: true })

async function send() {
	busy.value = true
	error.value = ''
	saved.value = false
	try {
		const kind = page.value === 'mine' ? 'letter' : page.value === 'santa' ? 'child' : 'santa'
		await axios.post(apiUrl('/' + entry.value!.listId), { kind, body: text.value })
		if (kind === 'letter') {
			saved.value = true
		} else {
			text.value = ''
		}
		await loadExchange()
	} catch (e) {
		error.value = getOcsErrorMessage(e) ?? t('secret_santa', 'Could not send.')
	}
	busy.value = false
}

const who = (kind: string) => kind === (page.value === 'santa' ? 'child' : 'santa')
	? t('secret_santa', 'You')
	: page.value === 'santa' ? t('secret_santa', 'Secret Santa') : me.value?.theirName
const heading = computed(() => {
	const name = me.value?.theirName ?? ''
	return {
		mine: t('secret_santa', 'My letter to my Secret Santa'),
		theirs: t('secret_santa', 'Letter from {name}', { name }, PLAIN_TEXT),
		santa: t('secret_santa', 'Chat with my Secret Santa'),
		child: t('secret_santa', 'Chat with {name}', { name }, PLAIN_TEXT),
		letters: t('secret_santa', 'Letters'),
		chats: t('secret_santa', 'Chats'),
		draws: t('secret_santa', 'Draw results'),
	}[page.value]
})
</script>

<template>
	<main :class="$style.page">
		<NcNoteCard v-if="failed" type="error" :text="t('secret_santa', 'Could not load the lists.')" />
		<p v-else-if="!entry">{{ t('secret_santa', 'Select a list from the menu or create a new one to start a gift exchange.') }}</p>
		<template v-else>
			<h2>{{ entry.name }} : {{ heading }}</h2>
			<p v-if="entry.deadline">{{ t('secret_santa', 'Final date: {date}. Letters are locked 10 days before.', { date: new Date(entry.deadline).toLocaleDateString() }) }}</p>
			<NcNoteCard v-if="entry.archived" type="info" :text="t('secret_santa', 'This list is archived and can not be changed.')" />
			<p v-if="page === 'theirs'" :class="$style.text">{{ me?.theirLetter ?? t('secret_santa', 'No letter yet.') }}</p>
			<template v-else-if="page === 'letters' && entry.pairs">
				<section v-for="pair in entry.pairs" :key="pair.receiver">
					<h3>{{ pair.receiver }}</h3>
					<p :class="$style.text">{{ pair.letter ?? t('secret_santa', 'No letter yet.') }}</p>
				</section>
			</template>
			<template v-else-if="page === 'chats' && entry.pairs">
				<section v-for="pair in entry.pairs" :key="pair.giver">
					<h3>{{ pair.giver }} → {{ pair.receiver }}</h3>
					<p v-if="!pair.chat.length">
						{{ t('secret_santa', 'No messages yet.') }}
					</p>
					<p v-for="(message, i) in pair.chat" :key="i" :class="$style.text">
						<strong>{{ message.kind === 'santa' ? pair.giver : pair.receiver }}</strong> : {{ message.body }}
					</p>
				</section>
			</template>
			<ul v-else-if="page === 'draws' && entry.pairs">
				<li v-for="pair in entry.pairs" :key="pair.giver">{{ pair.giver }} → {{ pair.receiver }}</li>
			</ul>
			<template v-else-if="me && (page === 'mine' || chat)">
				<p v-for="(message, i) in chat ?? []" :key="i" :class="$style.text"><strong>{{ who(message.kind) }}</strong> : {{ message.body }}</p>
				<NcNoteCard v-if="page === 'mine' && entry.locked" type="info" :text="t('secret_santa', 'Letters can no longer be changed.')" />
				<p v-if="page === 'mine' && readOnly" :class="$style.text">{{ me.myLetter ?? t('secret_santa', 'No letter yet.') }}</p>
				<template v-if="!readOnly">
					<textarea v-model="text" :class="$style.input" :rows="page === 'mine' ? 12 : 3" maxlength="4000" :aria-label="heading" />
					<NcButton variant="primary" :disabled="busy || !text.trim()" @click="send">
						{{ page === 'mine' ? t('secret_santa', 'Save') : t('secret_santa', 'Send') }}
					</NcButton>
				</template>
				<NcNoteCard v-if="saved" type="success" :text="t('secret_santa', 'Letter saved.')" />
				<NcNoteCard v-if="error" type="error" :text="error" />
			</template>
		</template>
	</main>
</template>

<style module>
.page { box-sizing: border-box; max-width: 800px; margin-inline: auto; padding: 48px 16px 16px; }
.text { white-space: pre-wrap; }
.input { width: 100%; }
</style>
