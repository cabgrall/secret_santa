<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->
<script setup lang="ts">
import type { Entry } from '../store/exchange.ts'

import { mdiEmailHeartOutline } from '@mdi/js'
import { t } from '@nextcloud/l10n'
import { computed, onMounted, reactive, watch } from 'vue'
import { useRoute } from 'vue-router'
import NcAppNavigationCaption from '@nextcloud/vue/components/NcAppNavigationCaption'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcAppNavigationList from '@nextcloud/vue/components/NcAppNavigationList'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import { entries, loadExchange } from '../store/exchange.ts'
import { PLAIN_TEXT } from '../utils/l10n.ts'

const route = useRoute()
const participations = computed(() => entries.value.filter((entry) => entry.me))
const opened = reactive<Record<string, boolean>>({})
onMounted(loadExchange)
// refresh after draws, archiving or deleting lists
watch(() => route.fullPath, loadExchange)

const to = (entry: Entry, page: string) => ({ name: 'letters', params: { listId: entry.listId, page } })
const title = (entry: Entry) => entry.archived ? t('secret_santa', '{name} - Archived', { name: entry.name }, PLAIN_TEXT) : entry.name
const withName = (text: string, entry: Entry) => t('secret_santa', text, { name: entry.me?.theirName ?? '' }, PLAIN_TEXT)
</script>

<template>
	<NcAppNavigationCaption v-if="participations.length" :name="t('secret_santa', 'My participations')" />
	<NcAppNavigationList v-if="participations.length" style="height: auto; flex: 0 1 auto; max-height: 60%">
		<NcAppNavigationItem v-for="entry in participations" :key="entry.listId" :name="title(entry)" allowCollapse :open="opened[entry.listId] ?? route.params.listId === entry.listId" @update:open="opened[entry.listId] = $event" @click="opened[entry.listId] = !(opened[entry.listId] ?? route.params.listId === entry.listId)">
			<template #icon>
				<NcIconSvgWrapper :path="mdiEmailHeartOutline" />
			</template>
			<template v-if="entry.me">
				<NcAppNavigationItem :name="t('secret_santa', 'My letter to my Secret Santa')" :to="to(entry, 'mine')" />
				<template v-if="entry.me.theirName !== null">
					<NcAppNavigationItem :name="withName('Letter from {name}', entry)" :to="to(entry, 'theirs')" />
				</template>
				<NcAppNavigationItem v-if="entry.me.santaChat" :name="t('secret_santa', 'Chat with my Secret Santa')" :to="to(entry, 'santa')" />
				<NcAppNavigationItem v-if="entry.me.theirName !== null" :name="withName('Chat with {name}', entry)" :to="to(entry, 'child')" />
			</template>
		</NcAppNavigationItem>
	</NcAppNavigationList>
</template>
