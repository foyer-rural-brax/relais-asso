import { createRouter, createWebHistory } from 'vue-router'
import { useSession } from './stores/session'

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/connexion', name: 'login', component: () => import('./views/LoginView.vue') },
    { path: '/', name: 'activities', component: () => import('./views/ActivitiesView.vue'), meta: { auth: true, section: 'call' } },
    { path: '/appel/:activityId', name: 'sessions', component: () => import('./views/SessionsView.vue'), meta: { auth: true, section: 'call' } },
    { path: '/appel/:activityId/:slotId/:date', name: 'call', component: () => import('./views/CallView.vue'), meta: { auth: true, section: 'call', focus: true } },
    { path: '/activites', name: 'catalog', component: () => import('./views/ActivitiesView.vue'), meta: { auth: true, section: 'catalog' } },
    { path: '/activites/:activityId', name: 'activity', component: () => import('./views/ActivityView.vue'), meta: { auth: true, section: 'catalog' } },
    { path: '/compte', name: 'account', component: () => import('./views/AccountView.vue'), meta: { auth: true, section: 'account' } },
    { path: '/saison', name: 'season', component: () => import('./views/SeasonView.vue'), meta: { auth: true, section: 'account' } },
    { path: '/preparation', name: 'preparation', component: () => import('./views/PreparationView.vue'), meta: { auth: true, section: 'catalog' } },
    { path: '/calendrier', name: 'calendar', component: () => import('./views/CalendarView.vue'), meta: { auth: true, section: 'calendar' } },
  ],
})

router.beforeEach((to) => {
  const session = useSession()
  if (to.meta.auth && !session.isAuthenticated) return { name: 'login' }
  // Avec une seule activité, les listes n'ont rien à proposer : ses séances sont à l'accueil, sa fiche dans le menu.
  const sole = session.soleActivity
  if (sole && to.name === 'catalog') return { name: 'activity', params: { activityId: sole } }
  if (sole && to.name === 'sessions' && to.params.activityId === sole) return { name: 'activities' }
})
