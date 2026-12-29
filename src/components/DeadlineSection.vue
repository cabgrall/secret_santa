<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->
<script setup lang="ts">
import axios from '@nextcloud/axios'
import { t } from '@nextcloud/l10n'
import { ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import { apiUrl, loadExchange } from '../store/exchange.ts'
import { getOcsErrorMessage } from '../utils/errors.ts'

const props = defineProps<{ listId: string, archived: boolean }>()
const date = ref('')
const status = ref('')

watch(() => props.listId, async (listId) => {
	date.value = ''
	status.value = ''
	const { data } = await axios.get(apiUrl(`/${listId}/deadline`))
	if (listId === props.listId) {
		date.value = data.ocs.data.deadline ?? ''
	}
}, { immediate: true })

async function save() {
	try {
		await axios.put(apiUrl(`/${props.listId}/deadline`), { deadline: date.value })
		status.value = t('secret_santa', 'Saved.')
		await loadExchange()
	} catch (e) {
		status.value = getOcsErrorMessage(e) ?? t('secret_santa', 'Could not send.')
	}
}
</script>

<template>
	<section>
		<h3>{{ t('secret_santa', 'Final date') }}</h3>
		<p>{{ t('secret_santa', 'Letters can not be changed during the last 10 days before this date.') }}</p>
		<input v-model="date" type="date" :disabled="archived" :aria-label="t('secret_santa', 'Final date')">
		<NcButton :disabled="archived" @click="save">{{ t('secret_santa', 'Save') }}</NcButton>
		<p role="status">{{ status }}</p>
	</section>
</template>
