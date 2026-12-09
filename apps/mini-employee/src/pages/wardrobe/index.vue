<script setup lang="ts">
definePage({ style: { navigationBarTitleText: '门店衣橱' } })

const categories = ['全部', '上装', '下装', '连衣裙', '外套', '鞋履']
const activeCategory = ref('全部')
const pieces = [
  { name: '亚麻混纺衬衫', info: '米白 · 春夏', price: '¥329', tone: 'linen' },
  { name: '直筒西装长裤', info: '炭灰 · 四季', price: '¥459', tone: 'slate' },
  { name: '短款针织开衫', info: '苔绿 · 春秋', price: '¥389', tone: 'olive' },
  { name: '垂感半身裙', info: '深棕 · 秋冬', price: '¥429', tone: 'brown' },
]
</script>

<template>
  <view class="wardrobe-page">
    <view class="page-head"><text class="eyebrow">栖木 · 淮海店</text><text class="title">门店衣橱</text><text class="desc">同店伙伴共同维护的精选单品</text></view>
    <view class="search">⌕ <text>搜索衣物、颜色或类别</text></view>
    <scroll-view scroll-x class="category-scroll"><view class="category-row"><text v-for="category in categories" :key="category" class="category" :class="{ active: activeCategory === category }" @click="activeCategory = category">{{ category }}</text></view></scroll-view>
    <view class="count-row"><text>全部单品</text><text>128 件　·　更新于 10:24</text></view>
    <view class="grid"><view v-for="piece in pieces" :key="piece.name" class="piece"><view class="visual" :class="piece.tone"><view class="shape" /><text class="placeholder">示意图</text></view><text class="piece-name">{{ piece.name }}</text><text class="piece-info">{{ piece.info }}</text><text class="price">{{ piece.price }}</text></view></view>
    <view class="add-button" @click="uni.navigateTo({ url: '/pages/wardrobe/add' })">＋　添加衣物</view>
  </view>
</template>

<style scoped lang="scss">
.wardrobe-page{min-height:100vh;padding:48rpx 34rpx 140rpx;background:#f7f7f2;color:#252b25;box-sizing:border-box}.page-head{display:flex;flex-direction:column}.eyebrow{font-size:18rpx;color:#8a938a}.title{margin-top:12rpx;font-size:42rpx;font-weight:650}.desc{margin-top:10rpx;font-size:21rpx;color:#818a81}.search{height:76rpx;margin-top:30rpx;padding:0 22rpx;border-radius:14rpx;background:#fff;display:flex;align-items:center;gap:16rpx;color:#718071;font-size:26rpx}.search text{font-size:21rpx;color:#a0a69e}.category-scroll{margin-top:24rpx;white-space:nowrap}.category-row{display:flex;gap:28rpx}.category{padding-bottom:14rpx;font-size:21rpx;color:#8c948c}.category.active{color:#435e49;border-bottom:3rpx solid #536e59;font-weight:600}.count-row{display:flex;justify-content:space-between;margin:28rpx 2rpx 18rpx;font-size:19rpx;color:#899189}.grid{display:grid;grid-template-columns:1fr 1fr;gap:28rpx 18rpx}.piece{min-width:0}.visual{height:290rpx;border-radius:15rpx;display:grid;place-items:center;position:relative;overflow:hidden}.linen{background:#e8e5dc}.slate{background:#e1e4df}.olive{background:#e0e6df}.brown{background:#ebe4dc}.shape{width:136rpx;height:188rpx;background:linear-gradient(110deg,#faf8f0,#cfcbbf);clip-path:polygon(30% 0,70% 0,100% 20%,84% 39%,75% 31%,78% 100%,22% 100%,25% 31%,16% 39%,0 20%)}.slate .shape{background:linear-gradient(90deg,#626b65,#929a92);clip-path:polygon(17% 0,83% 0,78% 42%,68% 100%,51% 100%,49% 47%,32% 100%,13% 100%,22% 42%)}.olive .shape{background:linear-gradient(100deg,#788775,#a6b09f)}.brown .shape{background:linear-gradient(100deg,#665a50,#978678);clip-path:polygon(18% 0,82% 0,78% 100%,54% 100%,50% 42%,46% 100%,22% 100%)}.placeholder{position:absolute;right:12rpx;bottom:10rpx;color:#858c84;font-size:15rpx}.piece-name,.piece-info,.price{display:block}.piece-name{margin-top:13rpx;font-size:21rpx}.piece-info{margin-top:7rpx;color:#8d958d;font-size:18rpx}.price{margin-top:8rpx;color:#536751;font-size:20rpx;font-weight:600}.add-button{position:fixed;left:34rpx;right:34rpx;bottom:36rpx;height:82rpx;border-radius:45rpx;background:#435b49;color:#fff;display:flex;align-items:center;justify-content:center;font-size:23rpx;box-shadow:0 8rpx 22rpx #354a3826}
</style>
