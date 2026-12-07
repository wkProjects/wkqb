# Local Kubernetes

DDEV uses the active Docker context. On OrbStack, enable Kubernetes and select its Docker and kubectl contexts. Apply `kubernetes/manifests.yaml` to the OrbStack cluster, then set the Kubernetes values in the ignored project `.env`:

```sh
kubectl --context orbstack apply -f kubernetes/manifests.yaml
kubectl --context orbstack -n wkqb get secret web-controller-token -o jsonpath='{.data.ca\.crt}' | base64 -d > k8s-ca.crt
kubectl --context orbstack -n wkqb get secret web-controller-token -o jsonpath='{.data.token}' | base64 -d
```

Set `KUBE_API_ENDPOINT=https://k8s.orb.local:26443`, `KUBE_CA_CERT=k8s-ca.crt`, and `KUBE_API_TOKEN` to the token printed above. Keep the remaining application settings from `.env.example` in the same `.env` file.

For Minikube's Docker driver on another machine, add an untracked `.ddev/docker-compose.minikube.yaml` to attach the web service to the external `minikube` network, and use that cluster's endpoint and credentials in `.env`:

```yaml
services:
  web:
    networks:
      - minikube
networks:
  minikube:
    external: true
```
