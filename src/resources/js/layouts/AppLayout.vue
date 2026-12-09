<template>
    <div class="app-layout">
        <Sidebar />

        <div class="app-content">
            <AppHeader />

            <main class="app-main">
                <RouterView />
            </main>
        </div>
    </div>
</template>

<script setup lang="ts">
import Sidebar from '../components/layout/AppSidebar.vue'
import AppHeader from '../components/layout/AppHeader.vue'
</script>
