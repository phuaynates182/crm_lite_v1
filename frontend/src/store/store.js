import { configureStore } from "@reduxjs/toolkit";
import authReducer from "./authSlice";
import quotationReducer from "./quotationSlice";
import purchaseOrderReducer from "./purchaseOrderSlice";
import clientReducer from "./clientSlice";

export const store = configureStore({
  reducer: {
    auth: authReducer,
    quotas: quotationReducer,
    purchaseOrders: purchaseOrderReducer,
    clients: clientReducer,
  },
  middleware: (getDefaultMiddleware) =>
    getDefaultMiddleware({
      serializableCheck: false,
    }),
});

// Tipos de estado para uso en componentes
export type RootState = ReturnType<typeof store.getState>;
export type AppDispatch = typeof store.dispatch;