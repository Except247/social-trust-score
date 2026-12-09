<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

const router = useRouter()

const sidebarRoutes = computed(() => {
    const rootRoute = router.options.routes.find((route) => route.path === '/')

    return (rootRoute?.children ?? [])
        .filter((route) => route.meta?.showInSidebar)
        .map((route) => ({
            name: route.name,
            title: route.meta?.title,
            path: route.path === '' ? '/' : `/${route.path}`,
        }))
})
</script>

<template>
    <aside class="sidebar">
        <div class="sidebar__top">
            <RouterLink to="/sources/create" class="sidebar__new-source">
                <span>＋</span>
                <span>Добавить источник</span>
            </RouterLink>
        </div>

        <div class="sidebar__section">
            <div class="sidebar__section-title">Навигация</div>

            <nav class="sidebar__nav">
                <RouterLink
                    v-for="route in sidebarRoutes"
                    :key="String(route.name)"
                    :to="route.path"
                    class="sidebar__item"
                    active-class="is-active"
                    exact-active-class="is-active"
                >
                    <span class="sidebar__item-title">
                        {{ route.title }}
                    </span>
                </RouterLink>
            </nav>
        </div>
    </aside>
</template>
