<script setup lang="ts">
import { useBranchStore } from '@/store'

definePage({ style: { navigationBarTitleText: '门店衣橱' } })

const branchStore = useBranchStore()
const categories = ['全部', '上装', '下装', '连衣裙', '外套', '鞋履']
const activeCategory = ref('全部')
const searchQuery = ref('')
const totalCount = 128
const pieces = [
  { name: '亚麻混纺衬衫', info: '米白 · 春夏', category: '上装', price: '¥329', tone: 'linen' },
  { name: '直筒西装长裤', info: '炭灰 · 四季', category: '下装', price: '¥459', tone: 'slate' },
  { name: '短款针织开衫', info: '苔绿 · 春秋', category: '外套', price: '¥389', tone: 'olive' },
  { name: '垂感半身裙', info: '深棕 · 秋冬', category: '下装', price: '¥429', tone: 'brown' },
]

const filteredPieces = computed(() => {
  const keyword = searchQuery.value.trim().toLowerCase()
  return pieces.filter((piece) => {
    const matchesCategory = activeCategory.value === '全部' || piece.category === activeCategory.value
    const searchableText = (piece.name + piece.info + piece.category).toLowerCase()
    const matchesKeyword = !keyword || searchableText.includes(keyword)
    return matchesCategory && matchesKeyword
  })
})

function openAddPage() {
  uni.navigateTo({ url: '/pages/wardrobe/add' })
}
</script>

<template>
  <view class="wardrobe-page">
    <view class="page-head">
      <text class="title">精选单品</text>
      <text class="store-name">{{ branchStore.currentBranch.name }}</text>
    </view>
    <view class="search">
      <wd-search v-model="searchQuery" variant="filled" hide-cancel placeholder-left placeholder="搜索衣物、颜色或类别" :maxlength="140" />
    </view>
    <view class="category-tabs">
      <wd-tabs v-model="activeCategory" slidable="always" color="#344e39" inactive-color="#5f6c61">
        <wd-tab v-for="category in categories" :key="category" :name="category" :title="category" />
      </wd-tabs>
    </view>
    <view class="count-row"><text>{{ activeCategory === '全部' ? '全部单品' : activeCategory }}</text><text>{{ filteredPieces.length }} / {{ totalCount }} 件　·　更新于 10:24</text></view>
    <view v-if="filteredPieces.length" class="grid"><view v-for="piece in filteredPieces" :key="piece.name" class="piece"><view class="visual" :class="piece.tone"><view class="shape" /><text class="placeholder">示意图</text></view><text class="piece-name">{{ piece.name }}</text><text class="piece-info">{{ piece.info }}</text><text class="price">{{ piece.price }}</text></view></view>
    <wd-empty v-else class="empty-state" icon="search-line" icon-size="64" tip="没有找到匹配衣物">
      <template #bottom><text class="empty-desc">试试更换关键词或类别</text></template>
    </wd-empty>
    <wd-button
      class="add-button"
      type="primary"
      size="large"
      round
      @click="openAddPage"
    >
      ＋ 添加衣物
    </wd-button>
  </view>
</template>

<style scoped lang="scss">
.wardrobe-page {
  --wot-search-padding: 0;
  --wot-search-bg: transparent;
  --wot-search-input-bg: #fff;
  --wot-search-input-radius: 16rpx;
  --wot-search-input-height: 86rpx;
  --wot-search-input-color: #252b25;
  --wot-search-icon-color: #718071;
  --wot-search-placeholder-color: #899189;
  --wot-tabs-nav-bg: transparent;
  --wot-tabs-nav-line-bg: #435b49;
  --wot-tabs-nav-item-padding: 20rpx 18rpx;
  --wot-tabs-nav-item-font-size: 28rpx;
  --wot-button-primary-bg: #435b49;
  --wot-button-primary-bg-active: #354a38;
  --wot-button-height-large: 44px;
  --wot-button-font-size-large: 30rpx;
  min-height: 100vh;
  padding: 34rpx 32rpx 230rpx;
  background: #f1f1f1;
  color: #252b25;
  box-sizing: border-box;
  /* #ifdef MP-WEIXIN */
  padding-bottom: calc(88rpx + 32px);
  /* #endif */
}
.page-head { display: flex; justify-content: space-between; align-items: baseline; gap: 12rpx; }
.title { font-size: 40rpx; font-weight: 650; }
.store-name { max-width: 50%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 24rpx; color: #68756a; }
.search { margin-top: 24rpx; }
.category-tabs { margin-top: 20rpx; }
.count-row{display:flex;justify-content:space-between;margin:28rpx 2rpx 18rpx;font-size:23rpx;color:#899189}.grid{display:grid;grid-template-columns:1fr 1fr;gap:28rpx 18rpx}.piece{min-width:0}.visual{height:290rpx;border-radius:15rpx;display:grid;place-items:center;position:relative;overflow:hidden}.linen{background:#e8e5dc}.slate{background:#e1e4df}.olive{background:#e0e6df}.brown{background:#ebe4dc}.shape{width:136rpx;height:188rpx;background:linear-gradient(110deg,#faf8f0,#cfcbbf);clip-path:polygon(30% 0,70% 0,100% 20%,84% 39%,75% 31%,78% 100%,22% 100%,25% 31%,16% 39%,0 20%)}.slate .shape{background:linear-gradient(90deg,#626b65,#929a92);clip-path:polygon(17% 0,83% 0,78% 42%,68% 100%,51% 100%,49% 47%,32% 100%,13% 100%,22% 42%)}.olive .shape{background:linear-gradient(100deg,#788775,#a6b09f)}.brown .shape{background:linear-gradient(100deg,#665a50,#978678);clip-path:polygon(18% 0,82% 0,78% 100%,54% 100%,50% 42%,46% 100%,22% 100%)}.placeholder{position:absolute;right:12rpx;bottom:10rpx;color:#858c84;font-size:21rpx}.piece-name,.piece-info,.price{display:block}.piece-name{margin-top:13rpx;font-size:27rpx}.piece-info{margin-top:7rpx;color:#8d958d;font-size:23rpx}.price{margin-top:8rpx;color:#536751;font-size:25rpx;font-weight:600}.empty-state{--wot-empty-icon-color:#9aa098;--wot-empty-text-color:#5f6c61;--wot-empty-text-font-size:28rpx;padding:90rpx 20rpx 20rpx}.empty-desc{display:block;margin-top:14rpx;font-size:24rpx;color:#9aa098}
.add-button {
  position: fixed;
  left: 32rpx;
  right: 32rpx;
  /* #ifdef MP-WEIXIN */
  bottom: 16px;
  /* #endif */
  /* #ifdef H5 */
  bottom: calc(16px + var(--window-bottom, 50px));
  /* #endif */
  /* #ifndef H5 || MP-WEIXIN */
  bottom: calc(66px + env(safe-area-inset-bottom));
  /* #endif */
  width: auto;
  margin: 0;
  --wot-button-radius-main: 45rpx;
  box-shadow: 0 8rpx 22rpx #354a3826;
}
</style>
