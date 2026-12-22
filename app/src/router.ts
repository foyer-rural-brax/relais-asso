import { createRouter, createWebHistory } from 'vue-router'
import { useSession } from './stores/session'

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/connexion', name: 'login', component: () => import('./views/LoginView.vue') },
    { path: '/', name: 'activities', component: () => import('./views/ActivitiesView.vue'), meta: { auth: true, section: 'call' } },
    { path: '/appel/:activityId', name: 'sessions', component: () => import('./views/SessionsView.vue'), meta: { auth: true, section: 'call' } },
    { path: '/appel/:activityId/:slotId/:date', name: 'call', component: () => import('./views/CallView.vue'), meta: { auth: true, section: 'call', focus: true } },
    {
      path: '/activites', name: 'catalog', component: () => import('./views/PlaceholderView.vue'),
      meta: { auth: true, section: 'catalog', title: 'Activités', icon: 'i-lucide-layout-grid',
        description: 'La fiche de chacune de vos activités : description, équipe, créneaux, horaires et inscrits.' },
    },
    {
      path: '/calendrier', name: 'calendar', component: () => import('./views/PlaceholderView.vue'),
      meta: { auth: true, section: 'calendar', title: 'Calendrier', icon: 'i-lucide-calendar-days',
        description: 'Les séances de vos activités, avec les vacances scolaires et les jours fériés.' },
    },
  ],
})

router.beforeEach((to) => {
  const session = useSession()
  if (to.meta.auth && !session.isAuthenticated) return { name: 'login' }
})
