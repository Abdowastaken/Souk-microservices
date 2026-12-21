# Jenkins de la CI locale SOUK : contrôleur + CLI Docker (le pipeline pilote
# le démon Docker de l'hôte par /var/run/docker.sock) et plugins préinstallés.
# Configuration (administrateur, job « souk-pipeline ») : casc.yaml (JCasC).
FROM jenkins/jenkins:lts-jdk17

USER root

# CLI Docker, plugins compose et buildx (le démon reste celui de l'hôte).
RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates curl gnupg \
    && install -m 0755 -d /etc/apt/keyrings \
    && curl -fsSL https://download.docker.com/linux/debian/gpg -o /etc/apt/keyrings/docker.asc \
    && chmod a+r /etc/apt/keyrings/docker.asc \
    && echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/debian $(. /etc/os-release && echo "$VERSION_CODENAME") stable" \
        > /etc/apt/sources.list.d/docker.list \
    && apt-get update \
    && apt-get install -y --no-install-recommends docker-ce-cli docker-compose-plugin docker-buildx-plugin \
    && rm -rf /var/lib/apt/lists/*

# Le dépôt local est monté en lecture seule (/souk-repo.git) : propriétaire
# différent de l'utilisateur jenkins, git doit l'accepter.
RUN git config --system --add safe.directory '*'

COPY casc.yaml /var/jenkins_casc/casc.yaml

USER jenkins

COPY plugins.txt /usr/share/jenkins/ref/plugins.txt
RUN jenkins-plugin-cli --plugin-file /usr/share/jenkins/ref/plugins.txt

# Pas d'assistant d'installation : tout vient de casc.yaml. Le job clone le
# dépôt monté localement (file://), ce que le plugin Git refuse par défaut.
ENV CASC_JENKINS_CONFIG=/var/jenkins_casc/casc.yaml \
    JAVA_OPTS="-Djenkins.install.runSetupWizard=false -Dhudson.plugins.git.GitSCM.ALLOW_LOCAL_CHECKOUT=true"
