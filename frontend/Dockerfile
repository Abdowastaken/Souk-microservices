FROM node:22-alpine AS build

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY . .

ARG VITE_API_URL=/api
ENV VITE_API_URL=${VITE_API_URL}
# Temps réel (Reverb via la gateway) et cartes : variables lues au build par Vite.
ARG VITE_REVERB_APP_KEY=
ARG VITE_REVERB_HOST=
ARG VITE_REVERB_PORT=
ARG VITE_REVERB_SCHEME=
ARG VITE_REVERB_PATH=/ws
ARG VITE_OSRM_URL=https://router.project-osrm.org
ARG VITE_OSRM_PROFIL=driving
ARG VITE_TUILES_URL=https://tile.openstreetmap.org/{z}/{x}/{y}.png
ENV VITE_REVERB_APP_KEY=${VITE_REVERB_APP_KEY} \
    VITE_REVERB_HOST=${VITE_REVERB_HOST} \
    VITE_REVERB_PORT=${VITE_REVERB_PORT} \
    VITE_REVERB_SCHEME=${VITE_REVERB_SCHEME} \
    VITE_REVERB_PATH=${VITE_REVERB_PATH} \
    VITE_OSRM_URL=${VITE_OSRM_URL} \
    VITE_OSRM_PROFIL=${VITE_OSRM_PROFIL} \
    VITE_TUILES_URL=${VITE_TUILES_URL}

RUN npm run build

FROM nginx:1.27-alpine

COPY nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /app/dist /usr/share/nginx/html

EXPOSE 80
