<script setup lang="ts">
import ParapheurPageHeader from '@/components/parapheur/ParapheurPageHeader.vue'
import SelectedFileList from '@/components/parapheur/SelectedFileList.vue'
import UserAutocomplete from '@/components/common/UserAutocomplete.vue'
import {
  confidentialityOptions,
  expectedActionOptions,
  priorityOptions,
} from '@/utils/parapheurUi'

definePage({
  meta: {
    action: 'create',
    subject: 'Document',
    navActiveLink: 'parapheur-nouveau',
  },
})

interface IssuingStructure {
  id: number
  code: string
  name: string
  parent?: { id: number; code: string; name: string } | null
}

const router = useRouter()
const userData = useCookie<Record<string, any> | null>('userData')

const documentTypes = ref<Array<{ id: number; name: string }>>([])
const structures = ref<Array<{ id: number; name: string; code: string }>>([])
const users = ref<Array<{ id: number; name: string; email: string }>>([])
const workflows = ref<Array<{ id: number; name: string; code: string }>>([])
const issuingStructure = ref<IssuingStructure | null>(null)
const structureTouched = ref(false)

const form = ref({
  object: '',
  reference: '',
  document_type_ids: [] as number[],
  structure_id: null as number | null,
  priority: 'normale',
  confidentiality: 'normal',
  expected_action: 'validation',
  due_date: '',
  document_date: '',
  transmit_mode: 'libre' as 'none' | 'libre' | 'predefini',
  transmit_to_ids: [] as number[],
  workflow_id: null as number | null,
  transmit_message: '',
})

const mainFile = ref<File | File[] | null>(null)
const piecesJointes = ref<File | File[] | null>(null)
const annexes = ref<File | File[] | null>(null)
const saving = ref(false)
const loading = ref(true)
const loadFailed = ref(false)
const errorMessage = ref('')

const selectedTypes = computed<number[]>({
  get: () => form.value.document_type_ids,
  set: value => {
    form.value.document_type_ids = value ?? []
  },
})

const selectedStructure = computed<number | null>({
  get: () => form.value.structure_id,
  set: value => {
    structureTouched.value = true
    form.value.structure_id = value
  },
})

const asFile = (value: File | File[] | null | undefined): File | null => {
  if (!value)
    return null

  return Array.isArray(value) ? (value[0] ?? null) : value
}

const asFiles = (value: File | File[] | null | undefined): File[] => {
  if (!value)
    return []

  return Array.isArray(value) ? value.filter(Boolean) : [value]
}

const cumulativeFiles = (target: typeof piecesJointes) => computed<File[] | null>({
  get: () => asFiles(target.value),
  set: value => {
    const incoming = asFiles(value)
    if (!incoming.length) {
      target.value = null

      return
    }

    const next = [...asFiles(target.value)]
    for (const file of incoming) {
      const exists = next.some(existing =>
        existing.name === file.name
        && existing.size === file.size
        && existing.lastModified === file.lastModified,
      )
      if (!exists)
        next.push(file)
    }
    target.value = next
  },
})

const piecesJointesInput = cumulativeFiles(piecesJointes)
const annexesInput = cumulativeFiles(annexes)

// Permet de resélectionner un fichier précédemment retiré.
const resetFileInput = (event: Event) => {
  const input = event.target as HTMLInputElement
  nextTick(() => {
    input.value = ''
  })
}

const canSubmit = computed(() =>
  Boolean(form.value.object.trim() && form.value.document_type_ids.length && !loading.value && !loadFailed.value),
)

const isOwnStructure = computed(() =>
  Boolean(issuingStructure.value && Number(form.value.structure_id) === Number(issuingStructure.value.id)),
)

const restoreIssuingStructure = () => {
  structureTouched.value = false
  form.value.structure_id = issuingStructure.value?.id ?? null
}

let structureRequest = 0

const refreshIssuingStructure = async () => {
  const request = ++structureRequest
  const data = await $api<{ structure: IssuingStructure | null }>('/meta/issuing-structure')
  if (request !== structureRequest)
    return

  issuingStructure.value = data.structure
  if (data.structure && !structures.value.some(s => Number(s.id) === Number(data.structure?.id)))
    structures.value = [...structures.value, data.structure]

  if (!structureTouched.value && !saving.value)
    form.value.structure_id = data.structure?.id ?? null
}

const load = async () => {
  loading.value = true
  loadFailed.value = false
  errorMessage.value = ''
  try {
    const [types, structs, people, circuits] = await Promise.all([
      $api('/meta/document-types'),
      $api('/meta/structures'),
      $api('/meta/users'),
      $api('/meta/workflows'),
    ])
    documentTypes.value = types
    structures.value = structs
    users.value = people
    workflows.value = circuits
    await refreshIssuingStructure()
  }
  catch (e: any) {
    loadFailed.value = true
    errorMessage.value = e?.data?.message || 'Impossible de charger les données du formulaire.'
  }
  finally {
    loading.value = false
  }
}

let lastRefresh = 0
const refreshOnReturn = async () => {
  if (document.visibilityState !== 'visible' || loading.value || loadFailed.value || saving.value)
    return
  if (Date.now() - lastRefresh < 1000)
    return

  lastRefresh = Date.now()
  try {
    await refreshIssuingStructure()
  }
  catch {
    // Conserver la structure déjà chargée en cas de coupure temporaire.
  }
}

watch(
  () => [
    userData.value?.id,
    userData.value?.structure?.id,
    userData.value?.mailContext?.current?.assignment_id,
  ],
  () => {
    if (!loading.value && !loadFailed.value)
      refreshIssuingStructure().catch(() => {})
  },
)

onMounted(() => {
  load()
  window.addEventListener('focus', refreshOnReturn)
  document.addEventListener('visibilitychange', refreshOnReturn)
})

onBeforeUnmount(() => {
  window.removeEventListener('focus', refreshOnReturn)
  document.removeEventListener('visibilitychange', refreshOnReturn)
})

const submit = async () => {
  if (saving.value)
    return

  errorMessage.value = ''
  if (!canSubmit.value) {
    errorMessage.value = 'Renseignez au minimum l’objet et le type de document.'

    return
  }

  saving.value = true
  try {
    const body = new FormData()
    const skip = ['document_type_ids', 'transmit_mode', 'transmit_to_ids', 'workflow_id', 'transmit_message']
    Object.entries(form.value).forEach(([key, value]) => {
      if (skip.includes(key))
        return
      if (value !== null && value !== '')
        body.append(key, String(value))
    })

    form.value.document_type_ids.forEach(id => body.append('document_type_ids[]', String(id)))

    const principal = asFile(mainFile.value)
    if (principal)
      body.append('main_file', principal)

    asFiles(piecesJointes.value).forEach(file => body.append('pieces_jointes[]', file))
    asFiles(annexes.value).forEach(file => body.append('annexes[]', file))

    if (form.value.transmit_mode === 'libre' && form.value.transmit_to_ids.length > 0) {
      form.value.transmit_to_ids.forEach(id => body.append('transmit_to_ids[]', String(id)))
      if (form.value.transmit_message)
        body.append('transmit_message', form.value.transmit_message)
    }
    if (form.value.transmit_mode === 'predefini' && form.value.workflow_id) {
      body.append('workflow_id', String(form.value.workflow_id))
      if (form.value.transmit_message)
        body.append('transmit_message', form.value.transmit_message)
    }

    const doc = await $api('/parapheur/documents', {
      method: 'POST',
      body,
    })

    await router.push({ name: 'parapheur-id', params: { id: doc.id } })
  }
  catch (e: any) {
    const errors = e?.data?.errors
    const firstError = errors ? (Object.values(errors).flat()[0] as string | undefined) : undefined
    errorMessage.value = firstError || e?.data?.message || 'Échec de l\'enregistrement'
    window.scrollTo({ top: 0, behavior: 'smooth' })
  }
  finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="new-document">
    <ParapheurPageHeader
      title="Nouveau document"
      subtitle="Déposez un dossier et lancez sa circulation"
      icon="tabler-file-plus"
    >
      <template #actions>
        <VBtn
          variant="tonal"
          color="secondary"
          :to="{ name: 'parapheur' }"
        >
          Retour
        </VBtn>
      </template>
    </ParapheurPageHeader>

    <VAlert
      v-if="errorMessage"
      type="error"
      variant="tonal"
      class="mb-6"
      closable
      @click:close="errorMessage = ''"
    >
      {{ errorMessage }}
      <template
        v-if="loadFailed"
        #append
      >
        <VBtn
          variant="text"
          color="error"
          @click="load"
        >
          Réessayer
        </VBtn>
      </template>
    </VAlert>

    <VProgressLinear
      v-if="loading"
      indeterminate
      color="primary"
      class="mb-4"
    />

    <VCard>
      <VCardText class="pa-6">
        <div class="parapheur-form-section">
          <div class="parapheur-form-section__title">
            <VIcon
              icon="tabler-file-description"
              color="primary"
              size="20"
            />
            Identification
          </div>
          <VRow>
            <VCol cols="12">
              <AppTextField
                v-model="form.object"
                label="Objet *"
                placeholder="Ex. Compte rendu réunion DSI"
              />
            </VCol>
            <VCol
              cols="12"
              md="6"
            >
              <AppTextField
                v-model="form.reference"
                label="Référence"
                placeholder="Auto si vide"
                hint="Laissée vide, une référence structure/année est générée"
                persistent-hint
              />
            </VCol>
            <VCol
              cols="12"
              md="6"
            >
              <AppAutocomplete
                v-model="selectedTypes"
                :items="documentTypes"
                item-title="name"
                item-value="id"
                label="Type de document *"
                placeholder="Sélectionner des types"
                hint="Plusieurs types peuvent être sélectionnés"
                persistent-hint
                no-data-text="Aucun type trouvé"
                multiple
                chips
                closable-chips
                clearable
                :loading="loading"
              />
            </VCol>
            <VCol
              cols="12"
              md="6"
            >
              <AppSelect
                v-model="selectedStructure"
                :items="structures"
                :item-title="(i: any) => `${i.code} — ${i.name}`"
                item-value="id"
                label="Structure émettrice"
                :loading="loading"
              />
              <button
                v-if="issuingStructure && !isOwnStructure"
                type="button"
                class="structure-reset"
                @click="restoreIssuingStructure"
              >
                Reprendre mon service
              </button>
              <div
                v-else-if="!loading && !issuingStructure"
                class="text-caption text-medium-emphasis mt-1"
              >
                Aucun service actif n’est associé à votre compte.
              </div>
            </VCol>
            <VCol
              cols="12"
              md="6"
            >
              <AppSelect
                v-model="form.expected_action"
                :items="expectedActionOptions"
                item-title="title"
                item-value="value"
                label="Action attendue"
              />
            </VCol>
          </VRow>
        </div>

        <div class="parapheur-form-section">
          <div class="parapheur-form-section__title">
            <VIcon
              icon="tabler-adjustments"
              color="primary"
              size="20"
            />
            Priorité & confidentialité
          </div>
          <VRow>
            <VCol
              cols="12"
              sm="6"
              lg="3"
            >
              <AppSelect
                v-model="form.priority"
                :items="priorityOptions"
                item-title="title"
                item-value="value"
                label="Priorité"
              />
            </VCol>
            <VCol
              cols="12"
              sm="6"
              lg="3"
            >
              <AppSelect
                v-model="form.confidentiality"
                :items="confidentialityOptions"
                item-title="title"
                item-value="value"
                label="Confidentialité"
              />
            </VCol>
            <VCol
              cols="12"
              sm="6"
              lg="3"
            >
              <AppTextField
                v-model="form.due_date"
                type="date"
                label="Date limite"
              />
            </VCol>
            <VCol
              cols="12"
              sm="6"
              lg="3"
            >
              <AppTextField
                v-model="form.document_date"
                type="date"
                label="Date du document"
              />
            </VCol>
</VRow>
        </div>

        <div class="parapheur-form-section">
          <div class="parapheur-form-section__title">
            <VIcon
              icon="tabler-paperclip"
              color="primary"
              size="20"
            />
            Fichiers
          </div>
<VRow>
            <VCol cols="12">
              <VFileInput
                v-model="mainFile"
                label="Document principal *"
                prepend-icon=""
                prepend-inner-icon="tabler-file"
                show-size
                clearable
                hint="PDF recommandé pour la prévisualisation"
                persistent-hint
              />
            </VCol>
            <VCol
              cols="12"
              md="6"
            >
              <VFileInput
                v-model="piecesJointesInput"
                label="Pièces jointes"
                @change="resetFileInput"
                prepend-icon=""
                prepend-inner-icon="tabler-paperclip"
                multiple
                clearable
                hint="Plusieurs fichiers autorisés"
                persistent-hint
              >
                <template #selection="{ fileNames }">
                  {{ fileNames.length }} {{ fileNames.length > 1 ? 'fichiers' : 'fichier' }}
                </template>
              </VFileInput>
              <SelectedFileList v-model="piecesJointes" />
            </VCol>
            <VCol
              cols="12"
              md="6"
            >
              <VFileInput
                v-model="annexesInput"
                label="Annexes"
                @change="resetFileInput"
                prepend-icon=""
                prepend-inner-icon="tabler-files"
                multiple
                clearable
                hint="Plusieurs fichiers autorisés"
                persistent-hint
              >
                <template #selection="{ fileNames }">
                  {{ fileNames.length }} {{ fileNames.length > 1 ? 'fichiers' : 'fichier' }}
                </template>
              </VFileInput>
              <SelectedFileList v-model="annexes" />
            </VCol>
          </VRow>
        </div>

        <div class="parapheur-form-section mb-0">
          <div class="parapheur-form-section__title">
            <VIcon
              icon="tabler-send"
              color="primary"
              size="20"
            />
            Transmission
          </div>
          <VRow>
            <VCol cols="12">
              <AppSelect
                v-model="form.transmit_mode"
                :items="[
                  { title: 'Enregistrer en brouillon (sans transmission)', value: 'none' },
                  { title: 'Transmission libre', value: 'libre' },
                  { title: 'Circuit prédéfini', value: 'predefini' },
                ]"
                item-title="title"
                item-value="value"
                label="Mode de transmission"
              />
            </VCol>
            <VCol
              v-if="form.transmit_mode === 'libre'"
              cols="12"
              md="6"
            >
              <UserAutocomplete
                v-model="form.transmit_to_ids"
                :items="users"
                label="Transmettre à"
                placeholder="Rechercher un destinataire…"
                hint="Plusieurs destinataires possibles (traitement en parallèle)"
                persistent-hint
                multiple
                chips
              />
            </VCol>
            <VCol
              v-if="form.transmit_mode === 'predefini'"
              cols="12"
              md="6"
            >
              <AppSelect
                v-model="form.workflow_id"
                :items="workflows"
                item-title="name"
                item-value="id"
                label="Circuit"
                clearable
              />
            </VCol>
            <VCol
              v-if="form.transmit_mode !== 'none'"
              cols="12"
              md="6"
            >
              <AppTextField
                v-model="form.transmit_message"
                label="Message de transmission"
              />
            </VCol>
          </VRow>
        </div>
      </VCardText>

      <VDivider />
      <VCardActions class="pa-4">
        <VBtn
          variant="text"
          :to="{ name: 'parapheur' }"
        >
          Annuler
        </VBtn>
        <VSpacer />
        <VBtn
          color="primary"
          variant="flat"
          size="large"
          prepend-icon="tabler-device-floppy"
          :loading="saving"
          :disabled="!canSubmit"
          @click="submit"
        >
          Enregistrer le dossier
        </VBtn>
      </VCardActions>
    </VCard>
  </div>
</template>

<style scoped>
.new-document {
  inline-size: 100%;
  max-inline-size: none;
}

.structure-reset {
  margin-block-start: 0.4rem;
  padding: 0;
  border: 0;
  background: none;
  color: rgb(var(--v-theme-primary));
  cursor: pointer;
  font-size: 0.78rem;
  text-decoration: underline;
}
</style>
