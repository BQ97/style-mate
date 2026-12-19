<script setup lang="ts">
import { onAppShow, onHide, onLaunch } from '@dcloudio/uni-app'
import { getCurrentInstance, onMounted, onUnmounted } from 'vue'
import { navigateToInterceptor, routeInterceptor } from '@/router/interceptor'
import { tabbarStore } from '@/tabbar/store'
import { permission } from '@/router/permission'

const { proxy } = (getCurrentInstance() || {}) as any
const router = proxy?.$router

router && permission.install(router)
routeInterceptor.install()

function guardAppRoute(path?: string, query?: Record<string, string>) {
  const pages = getCurrentPages()
  const currentPath = path || pages[pages.length - 1]?.route
  let targetPath = '/'
  if (currentPath)
    targetPath = currentPath.startsWith('/') ? currentPath : `/${currentPath}`
  navigateToInterceptor.invoke({ url: targetPath, query })
}

onLaunch((options) => {
  console.log('App.vue onLaunch', options)
  if (options?.path)
    guardAppRoute(options.path, options.query)
})

onAppShow((options) => {
  console.log('App.vue onShow', options)
  // 处理直接进入页面路由的情况：如h5直接输入路由、微信小程序分享后进入等
  // https://github.com/unibest-tech/unibest/issues/192
  guardAppRoute(options?.path, options?.query)
})
onHide(() => {
  console.log('App Hide')
})

// #ifdef H5
function syncTabbarWhenPageVisible() {
  if (document.visibilityState === 'visible') {
    tabbarStore.syncCurIdxByCurrentPageAsync()
  }
}

onMounted(() => {
  document.addEventListener('visibilitychange', syncTabbarWhenPageVisible)
  window.addEventListener('pageshow', syncTabbarWhenPageVisible)
})

onUnmounted(() => {
  document.removeEventListener('visibilitychange', syncTabbarWhenPageVisible)
  window.removeEventListener('pageshow', syncTabbarWhenPageVisible)
})
// #endif
</script>

<style lang="scss">
@use './themes/styles/sage.scss' as sage;
</style>
