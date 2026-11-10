FROM node:18-alpine

WORKDIR /usr/src/app

# Copiar archivos de configuración de Vite
COPY package*.json ./

# Instalar dependencias (React, Tailwind, Vite, etc.)
RUN npm install

# Copiar todo el código fuente
COPY . .

# Exponer el puerto de Vite (por defecto 5173)
EXPOSE 5173

# Comando de desarrollo de Vite
# Usamos --host para que sea accesible desde fuera del contenedor
CMD ["npm", "run", "dev", "--", "--host", "0.0.0.0"]