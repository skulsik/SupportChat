export default defineNuxtRouteMiddleware(async (to) => {
  const auth = useAuth()
  const user = await auth.loadUser()

  if (to.path === '/login') {
    if (user) {
      return navigateTo('/tickets')
    }

    return
  }

  if (!user) {
    return navigateTo('/login')
  }
})
