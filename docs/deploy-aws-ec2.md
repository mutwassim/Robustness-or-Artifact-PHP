# Deploy on AWS EC2 with Ansible

One Ubuntu EC2 instance runs the whole stack: the PHP API container and the Angular/Nginx container. Ansible runs **on that same instance**: it prepares the host, builds and starts the containers, and then configures the containers themselves. No Ansible install is needed on Windows.

```
Internet ──► :80  EC2 instance (Ubuntu 24.04, security group: 22 + 80)
                  ├── phishing-frontend  (Nginx, Angular)   host :80 → container :80
                  │        └── /api/*  ──►  phishing-backend (PHP 8.3 + Apache)  host :8080 (not opened publicly)
                  └── Ansible: deploy_ec2.yml (host) · install_monitoring.yml (containers)
```

## 1. Launch the instance (AWS console)

1. **EC2 → Launch instance**
   - Name: `phishing-detector`
   - AMI: **Ubuntu Server 24.04 LTS** (64-bit x86)
   - Instance type: **t3.small** (2 GB RAM) is recommended. `t2.micro` / `t3.micro` (free tier, 1 GB) also work because the playbook adds 2 GB of swap, but the first build is slow (10–20 min).
   - Key pair: create **`phishing-ec2`** (RSA, `.pem`) and download it.
   - Storage: **20 GB gp3**.
2. **Network settings → Create security group** `phishing-sg`, inbound rules:

   | Type | Port | Source | Why |
   | --- | --- | --- | --- |
   | SSH | 22 | **My IP** | Administration |
   | HTTP | 80 | Anywhere (0.0.0.0/0, ::/0) | Public web app for reviewers |

   Do **not** open 8080: the API is reached through Nginx on port 80 (`/api/...`).
3. Launch, then note the **Public IPv4 address** and **Public IPv4 DNS**. For an address that survives stop/start, allocate an **Elastic IP** and associate it with the instance.

## 2. Connect (Windows PowerShell)

```powershell
Move-Item $HOME\Downloads\phishing-ec2.pem $HOME\.ssh\
icacls $HOME\.ssh\phishing-ec2.pem /inheritance:r /grant:r "$($env:USERNAME):R"   # ssh refuses keys others can read
ssh -i $HOME\.ssh\phishing-ec2.pem ubuntu@<PUBLIC_IP>
```

## 3. Deploy with Ansible (on the instance)

```bash
sudo apt-get update && sudo apt-get install -y ansible git
git clone https://github.com/<owner>/<repo>.git app
cd app
ansible-playbook -i ansible/inventory.ini ansible/deploy_ec2.yml
```

`deploy_ec2.yml` installs Docker Engine and the Compose plugin, enables Docker on boot, lets `ubuntu` use Docker, creates a 2 GB swap file, writes `.env` (web app on port 80), runs `docker compose up -d --build`, and waits until `http://localhost/api/health` answers. The last task prints the models and PHP version that answered.

Open `http://<PUBLIC_IP>/` (or the public DNS name) in a browser.

## 4. Monitoring tools inside the containers

Log out and back in once so the `docker` group membership applies, then:

```bash
cd app
ansible-playbook -i ansible/inventory.ini ansible/install_monitoring.yml
ansible-playbook -i ansible/inventory.ini ansible/install_monitoring.yml   # second run: changed=0 for both containers
```

The playbook reaches the containers through the instance's Docker daemon (`community.docker.docker` connection), installs Python if missing, installs `procps` (`procps-ng` on Alpine), `htop` and `curl`, verifies them with `package_facts`, and checks that each service answers inside its container.

## 5. Check and operate

```bash
docker compose ps                      # both containers Up (healthy)
curl -s localhost/api/health           # {"status":"ok", ... "runtime":"php 8.3..."}
docker compose logs -f backend         # API logs
docker exec -it phishing-backend htop  # live process view (after install_monitoring.yml)
```

**Update to a new version:**

```bash
cd app && git pull
ansible-playbook -i ansible/inventory.ini ansible/deploy_ec2.yml
ansible-playbook -i ansible/inventory.ini ansible/install_monitoring.yml   # containers were rebuilt
```

## Optional: run Ansible from your own machine over SSH

Ansible's controller does not run on Windows; use WSL, Linux or macOS. In `ansible/inventory.ini`, replace the `[ec2]` line with the commented SSH line (public IP and key path), then:

```bash
ansible-playbook -i ansible/inventory.ini ansible/deploy_ec2.yml -l ec2 \
  -e repo_url=https://github.com/<owner>/<repo>.git
```

The `[containers]` group talks to the local Docker daemon, so run `install_monitoring.yml` on the instance as in step 4.

## Costs and clean-up

A running instance is billed by the hour, and so is an Elastic IP that isn't attached to a running instance. After the review, **stop** the instance (keeps the disk) or **terminate** it, and release the Elastic IP.

## Troubleshooting

| Symptom | Fix |
| --- | --- |
| Browser cannot reach the site | Security group must allow port 80; use `http://`, not `https://` |
| Build killed / very slow on t2.micro | Check swap with `free -h`; or use t3.small |
| `permission denied ... docker.sock` when running `install_monitoring.yml` | Log out and in again (docker group), or prefix with `sudo` |
| `/api/health` returns 503 | Backend image built without models: `docker compose build --no-cache backend` |
