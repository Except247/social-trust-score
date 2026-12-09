import { createRouter, createWebHistory } from 'vue-router'

import AppLayout from '../layouts/AppLayout.vue'
import SourcesCreatePage from '../pages/SourcesCreatePage.vue'

const routes = [
    {
        path: '/',
        component: AppLayout,
        children: [
            {
                path: '',
                redirect: { name: 'sources.create' },
            },
            {
                path: 'sources/create',
                name: 'sources.create',
                component: SourcesCreatePage,
                meta: {
                    title: 'Добавить источник',
                    showInSidebar: true,
                },
            },
        ],
    },
]

export const router = createRouter({
    history: createWebHistory(),
    routes,
})
