import { onScopeDispose, reactive, readonly, watch } from 'vue'
import { useTokenStore } from '@/store/token'
import { MAX_IMAGE_SIZE, parseCustomerImageUpload } from '@/api/customer-image'
import { parseRecognitionUpload } from '@/api/recognition'

type ImageStatus = 'empty' | 'choosing' | 'validating' | 'ready' | 'uploading' | 'succeeded' | 'failed' | 'cancelled'

interface ImageState {
  status: ImageStatus
  localPath: string
  imagePath: string
  progress: number
  error: string
  recognitionTask: { task_id: number, status: import('@/api/recognition').RecognitionStatus } | null
}

interface SelectedImage {
  path: string
  size: number
}

export function createCustomerImageUpload(getSession: () => string, refreshSession = () => {}, recognize = () => true) {
  const state = reactive<ImageState>({ status: 'empty', localPath: '', imagePath: '', progress: 0, error: '', recognitionTask: null })
  let selected: SelectedImage | undefined
  let generation = 0
  let task: UniApp.UploadTask | undefined

  function reset() {
    generation++
    task?.abort()
    task = undefined
    selected = undefined
    Object.assign(state, { status: 'empty', localPath: '', imagePath: '', progress: 0, error: '', recognitionTask: null })
  }

  const stop = watch(getSession, reset, { flush: 'sync' })

  function cancel() {
    if (!['choosing', 'validating', 'uploading'].includes(state.status))
      return
    generation++
    task?.abort()
    task = undefined
    state.status = 'cancelled'
    state.progress = 0
    state.error = '已取消'
  }

  function fail(message: string) {
    state.status = 'failed'
    state.error = message
    state.imagePath = ''
    state.recognitionTask = null
    state.progress = 0
  }

  function choose() {
    reset()
    refreshSession()
    const session = getSession()
    if (!session) {
      fail('请先登录')
      return
    }
    const id = generation
    state.status = 'choosing'
    try {
      uni.chooseMedia({
        count: 1,
        mediaType: ['image'],
        sizeType: ['compressed'],
        success(result) {
          if (id !== generation || getSession() !== session)
            return
          const file = result.tempFiles[0]
          if (!file?.tempFilePath || !Number.isSafeInteger(file.size) || file.size <= 0 || file.size > MAX_IMAGE_SIZE) {
            fail('请选择不超过 10 MB 的图片')
            return
          }
          selected = { path: file.tempFilePath, size: file.size }
          state.localPath = file.tempFilePath
          state.status = 'ready'
        },
        fail() {
          if (id === generation)
            fail('未能选择图片，请重试')
        },
      })
    }
    catch {
      if (id === generation)
        fail('未能选择图片，请重试')
    }
  }

  function upload() {
    if (!selected || !['ready', 'failed', 'cancelled'].includes(state.status))
      return
    refreshSession()
    const session = getSession()
    if (!session) {
      reset()
      fail('请先登录')
      return
    }
    if (!selected)
      return
    const id = ++generation
    const file = selected
    const recognitionUpload = recognize()
    state.status = 'validating'
    state.error = ''
    state.imagePath = ''
    state.progress = 0
    const extension = file.path.match(/\.([a-z0-9]+)$/i)?.[1]?.toLowerCase()
    const normalize = (type: string | undefined) => type?.toLowerCase() === 'jpg' ? 'jpeg' : type?.toLowerCase()
    if (!extension || !['jpeg', 'jpg', 'png', 'webp'].includes(extension)) {
      fail('图片仅支持 JPG、JPEG、PNG 或 WebP 格式')
      return
    }
    try {
      uni.getImageInfo({
        src: file.path,
        success(info) {
          if (id !== generation || getSession() !== session)
            return
          if (normalize(info.type) !== normalize(extension)) {
            fail('图片格式与文件扩展名不匹配')
            return
          }
          try {
            uni.compressImage({
              src: file.path,
              quality: 80,
              success(result) {
                if (id !== generation || getSession() !== session)
                  return
                if (!result.tempFilePath) {
                  fail('图片压缩失败，请重试')
                  return
                }
                state.status = 'uploading'
                try {
                  task = uni.uploadFile({
                    url: recognitionUpload ? '/customer/wardrobe/recognition-tasks' : '/customer/system/upload',
                    filePath: result.tempFilePath,
                    name: 'file',
                    success(response) {
                      if (id !== generation || getSession() !== session)
                        return
                      task = undefined
                      try {
                        if (recognitionUpload) {
                          const taskResult = parseRecognitionUpload(response.statusCode, response.data)
                          state.imagePath = taskResult.image_ref
                          state.recognitionTask = { task_id: taskResult.task_id, status: taskResult.status }
                        }
                        else {
                          state.imagePath = parseCustomerImageUpload(response.statusCode, response.data).url
                        }
                        state.status = 'succeeded'
                        state.progress = 100
                      }
                      catch (error) {
                        fail(error instanceof Error ? error.message : '图片上传失败，请重试')
                      }
                    },
                    fail() {
                      if (id === generation) {
                        task = undefined
                        fail('图片上传失败，请检查网络后重试')
                      }
                    },
                  })
                  task.onProgressUpdate((event) => {
                    if (id === generation && state.status === 'uploading' && Number.isFinite(event.progress))
                      state.progress = Math.max(0, Math.min(100, event.progress))
                  })
                }
                catch {
                  if (id === generation)
                    fail('图片上传失败，请重试')
                }
              },
              fail() {
                if (id === generation)
                  fail('图片压缩失败，请重试')
              },
            })
          }
          catch {
            if (id === generation)
              fail('图片压缩失败，请重试')
          }
        },
        fail() {
          if (id === generation)
            fail('无法读取所选图片，请重新选择')
        },
      })
    }
    catch {
      if (id === generation)
        fail('无法读取所选图片，请重新选择')
    }
  }

  function dispose() {
    reset()
    stop()
  }

  return { state: readonly(state), choose, upload, cancel, reset, dispose }
}

export function useCustomerImage(recognize = () => true) {
  const tokenStore = useTokenStore()
  tokenStore.updateNowTime()
  const image = createCustomerImageUpload(() => tokenStore.validToken, () => {
    tokenStore.updateNowTime()
  }, recognize)
  onScopeDispose(image.dispose)
  return image
}
