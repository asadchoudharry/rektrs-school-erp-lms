# Staging deployment checkpoint

Repository: `asadchoudharry/rektrs-school-erp-lms`

Target branch: `staging`

Deployment method: fast-forward the approved hotfix commit to `staging`. The configured Dokploy Git integration then receives the staging branch update and auto-redeploys.

Do not force-push. If `staging` moves before promotion, stop and reconcile first.
