import { createStore } from 'vuex'
import EventModule from './modules/EventModule'
import UserModule from './modules/UserModule'
import ContactModule from './modules/ContactModule'
import StoreModule from './modules/StoreModule'
import SubscriptionsModule from './modules/SubscriptionsModule'
import AppModule from './modules/AppModule'
import WhatsAppModule from './modules/WhatsAppModule'
import CacheModule from './modules/CacheModule'
import AssistantModule from './modules/AssistantModule'

// Create Vuex module
const module = createStore({
  modules: {
    event: EventModule,
    user: UserModule,
    contact: ContactModule,
    store: StoreModule,
    subscriptions: SubscriptionsModule,
    app: AppModule,
    whatsapp: WhatsAppModule,
    cache: CacheModule,
    assistant: AssistantModule,
  },
  plugins: [
    // Logout / login / 401 clear the cache: the assistant's chat (another user's event data) goes with it.
    (store) => {
      store.subscribeAction({
        after: (action) => {
          if (action.type === 'cache/clear') {
            store.commit('assistant/RESET_EVENT', 0)
            store.commit('assistant/SET_OPEN', false)
          }
        },
      })
    },
  ],
})

export default module