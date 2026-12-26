<script setup lang="ts">
const props = defineProps<{
  modelValue: File | File[] | null
}>()

const emit = defineEmits<{
  'update:modelValue': [value: File[] | null]
}>()

const files = computed<File[]>(() => {
  if (!props.modelValue)
    return []

  return Array.isArray(props.modelValue) ? props.modelValue.filter(Boolean) : [props.modelValue]
})

type PreviewKind = 'pdf' | 'image' | 'text' | null

const imageTypes: Record<string, string> = {
  png: 'image/png',
  jpg: 'image/jpeg',
  jpeg: 'image/jpeg',
  gif: 'image/gif',
  webp: 'image/webp',
}

const extension = (file: File) => file.name.split('.').pop()?.toLowerCase() ?? ''

const previewKind = (file: File): PreviewKind => {
  const ext = extension(file)
  if (ext === 'pdf')
    return 'pdf'
  if (imageTypes[ext])
    return 'image'
  if (ext === 'txt')
    return 'text'

  return null
}

const dialog = ref(false)
const previewFile = ref<File | null>(null)
const previewUrl = ref('')
const previewText = ref('')
const previewError = ref('')
let previewRequest = 0

const releasePreview = () => {
  previewRequest++
  if (previewUrl.value)
    URL.revokeObjectURL(previewUrl.value)
  previewUrl.value = ''
  previewText.value = ''
  previewError.value = ''
}

const openPreview = async (file: File) => {
  const kind = previewKind(file)
  if (!kind)
    return

  releasePreview()
  const request = previewRequest
  previewFile.value = file
  dialog.value = true

  try {
    if (kind === 'text') {
      const text = await file.text()
      if (request === previewRequest)
        previewText.value = text
    }
    else {
      const type = kind === 'pdf' ? 'application/pdf' : imageTypes[extension(file)]
      previewUrl.value = URL.createObjectURL(new Blob([file], { type }))
    }
  }
  catch {
    if (request === previewRequest)
      previewError.value = 'Impossible d’afficher ce fichier.'
  }
}

watch(dialog, open => {
  if (!open)
    releasePreview()
})

onBeforeUnmount(releasePreview)

const remove = (index: number) => {
  const next = files.value.filter((_, i) => i !== index)
  emit('update:modelValue', next.length ? next : null)
}

const download = (file: File) => {
  const url = URL.createObjectURL(file)
  const link = document.createElement('a')
  link.href = url
  link.download = file.name
  document.body.appendChild(link)
  link.click()
  link.remove()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}

const formatSize = (size: number) => {
  if (size < 1024)
    return `${size} o`
  if (size < 1024 * 1024)
    return `${(size / 1024).toFixed(1)} Ko`

  return `${(size / (1024 * 1024)).toFixed(1)} Mo`
}
</script>

<template>
  <ul
    v-if="files.length"
    class="selected-files"
  >
    <li
      v-for="(file, index) in files"
      :key="index"
      class="selected-files__item"
    >
      <VIcon
        icon="tabler-file-text"
        size="20"
        class="text-medium-emphasis flex-shrink-0"
      />
      <div class="selected-files__info">
        <button
          v-if="previewKind(file)"
          type="button"
          class="selected-files__name selected-files__link"
          :title="file.name"
          @click="openPreview(file)"
        >
          {{ file.name }}
        </button>
        <span
          v-else
          class="selected-files__name"
          :title="file.name"
        >{{ file.name }}</span>
        <span class="selected-files__size">{{ formatSize(file.size) }}</span>
      </div>
      <VBtn
        v-if="previewKind(file)"
        icon="tabler-eye"
        variant="text"
        size="small"
        color="primary"
        title="Voir"
        :aria-label="`Voir ${file.name}`"
        @click="openPreview(file)"
      />
      <VBtn
        v-else
        icon="tabler-download"
        variant="text"
        size="small"
        color="secondary"
        title="Télécharger"
        :aria-label="`Télécharger ${file.name}`"
        @click="download(file)"
      />
      <VBtn
        icon="tabler-x"
        variant="text"
        size="small"
        color="secondary"
        title="Retirer"
        :aria-label="`Retirer ${file.name}`"
        @click="remove(index)"
      />
    </li>
  </ul>

  <VDialog
    v-model="dialog"
    max-width="1000"
    scrollable
  >
    <VCard v-if="previewFile">
      <VCardTitle class="d-flex align-center justify-space-between gap-2">
        <span class="text-truncate">{{ previewFile.name }}</span>
        <VBtn
          icon="tabler-x"
          variant="text"
          size="small"
          aria-label="Fermer l’aperçu"
          @click="dialog = false"
        />
      </VCardTitle>
      <VDivider />
      <VCardText class="pa-0 selected-files__preview">
        <VAlert
          v-if="previewError"
          type="error"
          variant="tonal"
        >
          {{ previewError }}
        </VAlert>
        <iframe
          v-else-if="previewKind(previewFile) === 'pdf' && previewUrl"
          :src="previewUrl"
          :title="previewFile.name"
          class="selected-files__frame"
        />
        <img
          v-else-if="previewKind(previewFile) === 'image' && previewUrl"
          :src="previewUrl"
          :alt="previewFile.name"
          class="selected-files__image"
        >
        <pre
          v-else-if="previewKind(previewFile) === 'text'"
          class="selected-files__text"
        >{{ previewText }}</pre>
      </VCardText>
    </VCard>
  </VDialog>
</template>

<style scoped>
.selected-files {
  margin: 0.5rem 0 0;
  padding: 0;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 6px;
  list-style: none;
}

.selected-files__item {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.5rem 0.5rem 0.5rem 0.75rem;
}

.selected-files__item + .selected-files__item {
  border-block-start: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.selected-files__info {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-inline-size: 0;
}

.selected-files__name {
  overflow: hidden;
  font-size: 0.875rem;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.selected-files__link {
  padding: 0;
  border: 0;
  background: none;
  color: rgb(var(--v-theme-primary));
  cursor: pointer;
  text-align: start;
}

.selected-files__link:hover {
  text-decoration: underline;
}

.selected-files__size {
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
  font-size: 0.75rem;
}

.selected-files__preview {
  background: rgb(var(--v-theme-background));
}

.selected-files__frame {
  display: block;
  inline-size: 100%;
  block-size: 75vh;
  border: 0;
}

.selected-files__image {
  display: block;
  max-inline-size: 100%;
  max-block-size: 75vh;
  margin: auto;
  object-fit: contain;
}

.selected-files__text {
  margin: 0;
  padding: 1rem;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
</style>
