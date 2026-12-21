import { createRouter, createWebHistory } from 'vue-router'
import { useSession } from './stores/session'

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/connexion', name: 'login', component: () => import('./views/LoginView.vue') },
    { path: '/', name: 'activities', component: () => import('./views/ActivitiesView.vue'), meta: { auth: true } },
    { path: '/appel/:activityId', name: 'call', component: () => import('./views/CallView.vue'), meta: { auth: true } },
  ],
})

router.beforeEach((to) => {
  const session = useSession()
  if (to.meta.auth && !session.isAuthenticated) return { name: 'login' }
})
