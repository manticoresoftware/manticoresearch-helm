# Manticore Search Helm Chart

**Version:** 32.1.3-20261228

The Manticore Search Helm Chart is designed to deploy and manage Manticore Search in Kubernetes. It ensures high availability with out-of-the-box replication and improves read throughput through automatic load balancing.

---


## Features

### What This Helm Chart Does
- Deploys a StatefulSet with one or multiple Manticore Search pods (workers) to form a replication cluster.
- Rolls out a Deployment with one or multiple Manticore Search load balancer instances (configurable in `values.yaml`).
- Deploys essential Kubernetes services.
- Provides a Prometheus exporter for monitoring running Manticore Search instances.

### Capabilities
- **Cluster Replication:** Create a table on any worker pod, add it to the cluster, and it replicates to all other pods.
- **Scaling:** Scale the workers' StatefulSet up or down, automatically adding or removing replicas in the cluster.
- **Resilience:** Workers that recover from downtime automatically sync with the active workers in the cluster.
- **Load Balancing:** Search requests made to the balancer are routed to one of the workers.
- **Automatic Data Compaction:** [Index compaction](https://manual.manticoresearch.com/Securing_and_compacting_an_index/Compacting_an_index#Compacting-an-index) is handled automatically.
- **Direct Read/Write Access:** Can perform reading and writing operations directly on any worker pod using Kubernetes' built-in load balancing capabilities, bypassing the need for the balancer provided by the helm chart.
---

## Installation

### Installation from Helm Repository
```bash
helm repo add manticoresearch https://helm.manticoresearch.com
# Update values.yaml if needed
helm install manticore -n manticore --create-namespace manticoresearch/manticoresearch
```

> **Upgrading a replication cluster from 29.9.0?** The replication protocol has changed since 29.9.0. A standard rolling Helm upgrade is not supported. Plan downtime and follow the [cluster upgrade instructions](https://manual.manticoresearch.com/Changelog#Upgrading-from-29.9.0) before deploying this chart.

### Installation from GitHub (Development Version)
```bash
git clone https://github.com/manticoresoftware/manticoresearch-helm
cd manticoresearch-helm/charts/manticoresearch/
# Update values.yaml if needed
helm install manticore -n manticore --create-namespace .
```
For a specific release version, use:
```bash
git checkout <release-tag>
```
or download an archive from [GitHub releases](https://github.com/manticoresoftware/manticoresearch-helm/releases).

---

## Quick Start Guide

1. **Export Namespace and Chart Name for Convenience**
   ```bash
   export NAMESPACE=manticore
   export CHART_NAME=helm
   ```

2. **Wait for All Pods to Start**
   ```bash
   kubectl --namespace $NAMESPACE get po
   ```

3. **Forward Ports**

   If you need to expose an HTTP port, you should use **9308** instead of **9306**.

   Ports for SQL/HTTP protocols are configurable via searchd settings. see [Searchd Configuration.](https://manual.manticoresearch.com/dev/Server_settings/Searchd#listen)

    - **Worker Ports:**
      ```bash
      kubectl --namespace $NAMESPACE port-forward service/${CHART_NAME}-manticoresearch-worker-svc 7306:9306
      ```
    - **Load Balancer Ports:**
      ```bash
      kubectl --namespace $NAMESPACE port-forward service/${CHART_NAME}-manticoresearch-balancer-svc 6306:9306
      ```
      

4. **Connect to the Worker**
    - **SQL:**
      ```bash
      mysql -h0 -P7306
      ```
    - **HTTP:** If you plan to use HTTP, you can skip this step.

5. **Create Your First Table**
    - **SQL:**
      ```sql
      CREATE TABLE idx(title text);
      ```
    - **HTTP:**
      ```bash
      curl 0:7038/cli -d "create table idx(title text)"
      ```

6. **Add the Table to the Cluster**
    - **SQL:**
      ```sql
      ALTER CLUSTER manticore_cluster ADD idx;
      ```
    - **HTTP:**
      ```bash
      curl 0:7038/cli -d "alter cluster manticore_cluster add idx"
      ```

7. **Insert Data into the Table**
    - **SQL:**
      ```sql
      INSERT INTO manticore_cluster:idx (title) VALUES ('dog is brown'), ('mouse is small');
      ```
    - **HTTP:**
      ```bash
      curl -H "Content-Type: application/x-ndjson" localhost:7308/bulk -d '
      {"insert": {"cluster":"manticore_cluster", "table" : "idx", "doc": { "title" : "dog is brown" } } }
      {"insert": {"cluster":"manticore_cluster", "table" : "idx", "doc": { "title" : "mouse is small" } } }'
      ```

8. **Search Through the Balancer**
    - **SQL:**
      ```bash
      mysql -h0 -P6306 -e "SELECT * FROM idx WHERE match('dog')"
      ```
    - **HTTP:**
      ```bash
      curl -X "POST" localhost:6308/search -d '{"table" : "idx", "query": { "match": { "_all": "dog" } } }'
      ```

9. **Scale the Cluster**
   ```bash
   kubectl scale statefulsets manticore-manticoresearch-worker -n manticore --replicas=5
   ```

---

## Q&A

### Where is the Data Stored?
Data is stored in PersistentVolumeClaims (PVCs). Each worker pod has its own volume. By default, the PVC size is 1Gi (configurable via `worker.persistence.size`).

To assign a [Kubernetes VolumeAttributesClass](https://kubernetes.io/docs/concepts/storage/volume-attributes-classes/) to worker PVCs, set `worker.persistence.volumeAttributesClassName`. This is useful for CSI drivers that implement `ModifyVolume`, for example to change provisioned IOPS or throughput. The class must already exist in the cluster; leave the value empty to omit the field. VolumeAttributesClass is generally available in Kubernetes 1.34 and later.

### How is High Availability Achieved?
- **Replication:** Synchronous master-master replication ensures data durability.
- **Data Persistence:** Worker volumes retain data even if pods are deleted.
- **Advanced Recovery Logic:** High availability is further supported by advanced recovery mechanisms, enabling data restoration through [Backup and Restore](https://manual.manticoresearch.com/dev/Securing_and_compacting_a_table/Backup_and_restore#Backup-and-Restore ).

### What happens when a worker pod goes back up?
It reuses the data existing before it went down. Then it tries to join the cluster and if the data is fresh enough it will catch up by applying recent changes occurred in the cluster, otherwise it will do full sync like if it was a completely new worker. If it can't find the cluster at all it will try to join the oldest node or node 0 (see below about replication modes).

### How Do I Delete Data?
You can truncate or delete tables, manually clean volumes, or delete the entire namespace.

### What Happens When a New Worker Pod is Added?
- The new pod starts and runs a side process to check for active nodes.
- It joins the oldest node or the cluster's primary worker.
- The pod waits until it fully syncs before becoming operational.

### What happens if I uninstall the helm chart?
The volumes will still retain the data and if you install the chart again to the same namespace you'll be able to access it.

### What Is the Balancer and How Does It Work?

The balancer in Manticore Search is an optional component for managing high availability (HA) in a replication cluster. It distributes read operations efficiently across available worker pods, while write operations bypass the balancer and are sent directly to the worker pods.

**Pros:**
* Enhances HA by efficiently balancing read requests.

**Cons:**
* Increases usage complexity, as it requires different entry points for read and write operations.

#### Key Functions of the Balancer:
- **Read Operations:** The balancer intelligently routes read queries (`SELECT`) to the most appropriate workers based on their status and availability. This ensures load is distributed evenly across active workers, enhancing cluster efficiency and reliability.
- **Write Operations:** Writes (`INSERT`, `UPDATE`, etc.) should be manually sent directly to the worker pods, bypassing the balancer.

#### How the Balancer Works:
1. **Dynamic Synchronization:**
   - If `balancer.enabled` is set to `true` (default), the balancer checks the table configuration on the first active worker every 5 seconds (configurable via the `balancer.runInterval` parameter).
   - If the configuration changes, the balancer reloads to align with the updated list of tables and available workers.

2. **Event-Driven Updates:**
   - When a worker starts or stops, it sends a signal to the balancer, prompting immediate synchronization without waiting for the interval.

3. **High Availability Strategy:**
   - The balancer achieves HA by using `table_ha_strategy: nodeads`, ensuring queries are routed only to healthy nodes.

4. **Replica Redundancy:**
   - To further improve HA for read operations, you can increase the number of balancer replicas by adjusting the `balancer.replicaCount` parameter in `values.yaml`.

#### Configuration Options:
- **Custom Behavior:** You can customize the balancer’s behavior using its HA strategy (`table_ha_strategy`).
- **Enhanced Performance:** Scaling the number of balancer replicas improves the cluster’s ability to handle read requests.
- **Persistent Remote Agents:** Set `balancer.config.agent.conn` to `pconn` to generate remote agents with `[conn=pconn]`. To make persistent connections effective, also set `persistent_connections_limit` to a value greater than `0` in `balancer.config.content`.

Example:

```yaml
balancer:
  config:
    agent:
      conn: pconn
    content: |
      searchd
      {
        listen = /var/run/mysqld/mysqld.sock:mysql
        listen = 9306:mysql
        listen = 9308:http
        listen = 9312
        persistent_connections_limit = 128
        query_log = /dev/stdout
        query_log_format = sphinxql
        pid_file = /var/run/manticore/searchd.pid
        binlog_path = /var/lib/manticore
        shutdown_timeout = 25s
      }
```


  For more details, refer to the [Load Balancing documentation](https://manual.manticoresearch.com/dev/Creating_a_cluster/Remote_nodes/Load_balancing#Load-balancing).

### How does Automatic Table Compaction work?

The Helm chart for Manticore Search provides two types of automatic table compaction:  
1. **Built-in auto compaction**: Enabled by default in Manticore Search itself.  
2. **Helm chart-provided auto compaction**: Can be enabled and configured separately as described below.

To enable the Helm chart-provided auto compaction, update `values.yaml` and set `optimize.enabled = true`. The frequency of disk chunk merging attempts is controlled by the `optimize.interval` parameter.

The Helm chart-provided auto compaction works as follows:
1. Ensures that only one compaction session runs at a time by checking whether the previous session has completed or has not started.
2. If all conditions are met, retrieves information about pods labeled with `component=worker + instance` and performs compaction on each pod sequentially.
3. Selects the table that will benefit the most from compaction.
4. Calculates the optimal chunk count to retain after compaction based on available CPU cores:
   - Uses the pod’s CPU limits if specified.
   - Defaults to the host’s total CPU cores if limits are not set.
5. Executes compaction with `cutoff=<cpuCores * values.optimize.coefficient>`.

By distinguishing between the default Manticore Search auto compaction and the one provided by the Helm chart, you can choose and configure the option that best fits your needs.

### How does replication work?
The replication script affects only worker pods. Each worker does the following every time it starts:
![Replication workflow](replication.jpg)

### What's the Difference Between the Replication Modes?

The Manticore Search Helm chart supports two replication modes: **master-to-master** and **master-to-slave**. These modes determine how a worker pod behaves when it joins a cluster or reconnects after being disconnected.

#### Master-to-Master Replication Mode

In this mode, a worker pod connects to the oldest node in the cluster. Write queries are routed through the service and load-balanced across all workers, providing **high availability for writes**.

- **Advantages:** This mode is recommended for most use cases as it ensures that writes are distributed among all active nodes.
- **Potential Risk:** In scenarios involving a complete cluster shutdown and with `quorumRecovery` enabled, data loss can occur if writes are made to different workers during downtime. For example, if worker 0 stops but writes continue to worker 1, and then worker 1 stops while writes are directed to worker 2, restarting the cluster from worker 0 may result in the loss of the writes made to workers 1 and 2.

#### Master-to-Slave Replication Mode

In this mode, all writes are directed to worker 0. Other workers connect to worker 0 if they lose cluster information.

- **Advantages:** This mode guarantees data consistency since worker 0 always holds the most up-to-date data.
- **Limitations:** **Writes are not highly available.** If worker 0 goes down, no writes can be processed until it is restored

Note: This mode is not available if the Manticore Load Balancer is disabled.

### What Is `quorumRecovery`?

`quorumRecovery` addresses scenarios where a cluster loses a majority of its nodes, leading to a loss of quorum and blocking writes.

- When `quorumRecovery: true` is set, Manticore automatically attempts to recover the quorum by reinitializing the cluster from the oldest worker or worker 0, depending on the replication mode.

#### Master to master quorum recovery
![Master to Master quorum recovery scheme](m2m_quorum.jpg)

#### Master to slave quorum recovery
![Master to slave quorum recovery scheme](m2s_quorum.jpg)

## Making Queries to the Cluster

By default, read and write operations are separated to achieve additive high availability (HA) using the built-in Manticore Search [Load Balancing](https://manual.manticoresearch.com/dev/Creating_a_cluster/Remote_nodes/Load_balancing#Load-balancing).

If this behavior is unnecessary or having separate entry points for reads and writes is inconvenient, you can disable it by setting `balancer.enabled` to `false` in `values.yaml`. In this case, a single entry point will handle all requests:
- MySQL protocol: `{your-chart-name}-manticoresearch-worker-svc.manticore:9306`
- HTTP: `{your-chart-name}-manticoresearch-worker-svc.manticore:9308`

Below is an explanation of how to interact with the cluster when **Manticore Search Load Balancer** is enabled:

### Writes

Write queries (`INSERT`, `UPDATE`, `DELETE`, `REPLACE`, `TRUNCATE`, `ALTER`) should be sent directly to the worker pods. These queries can be made to any worker pod.

#### How to Connect:
- **MySQL:** `{your-chart-name}-manticoresearch-worker-svc.manticore:9306`
- **HTTP:** `{your-chart-name}-manticoresearch-worker-svc.manticore:9308`

### Reads

Read queries should be routed through the balancer deployment for optimal distribution across worker pods. While running a `SELECT` query directly on a worker pod is possible, it will not leverage load balancing or routing to the most appropriate worker.

#### How to Connect:
- **MySQL:** `{your-chart-name}-manticoresearch-balancer-svc.manticore:9306`
- **HTTP:** `{your-chart-name}-manticoresearch-balancer-svc.manticore:9308`

### Explanation of Connection Parameters:

- **`{your-chart-name}`**: The chart name specified during `helm install`.
- **`manticoresearch-worker-svc.`**: The worker service name.
- **`manticore.`**: The namespace where the Helm chart is installed.

For more details, refer to the [Kubernetes documentation](https://kubernetes.io/docs/concepts/services-networking/dns-pod-service/).

---

## Versioning

We follow a custom versioning scheme to align with **Helm best practices** and **Manticore Search releases**.

If we need to publish a new chart release **without updating the underlying Manticore Search version**, we append a date-based suffix to the existing version:

```
X.Y.Z → X.Y.Z-yyyymmdd
```

This allows us to:
* Keep the **Manticore Search version (X.Y.Z)** in sync with what’s actually used
* Track **Helm chart-level changes** independently (e.g., improvements in templates, values, logic, etc.)

For example, if the chart uses Manticore Search 9.2.14, and we improve the chart logic on April 22, 2025, the new chart version would be:

``` 
9.2.14-20250422
```

---

## Wordforms

Wordforms can be provided from Kubernetes ConfigMaps or from any extra volume mounted into worker pods.

Create a ConfigMap from local wordforms files:

```bash
kubectl create configmap product-wordforms \
  --from-file=products.txt=./wordforms/products.txt
```

Mount it into workers:

```yaml
worker:
  wordforms:
    enabled: true
    mountPath: /usr/share/manticore/wordforms
    configMaps:
      - name: product-wordforms
        items:
          - key: products.txt
            path: products/products.txt
```

Use the mounted file in table settings:

```sql
CREATE TABLE products(title text) wordforms='/usr/share/manticore/wordforms/products/products.txt';
```

For multiple tables, create separate ConfigMaps or use separate keys/paths:

```yaml
worker:
  wordforms:
    enabled: true
    configMaps:
      - name: product-wordforms
      - name: article-wordforms
        items:
          - key: en.txt
            path: articles/en.txt
```

For large wordforms, use a PVC or another Kubernetes volume:

```yaml
worker:
  wordforms:
    enabled: true
    extraVolumes:
      - name: wordforms-pvc
        persistentVolumeClaim:
          claimName: manticore-wordforms
    extraVolumeMounts:
      - name: wordforms-pvc
        mountPath: /usr/share/manticore/wordforms-large
        readOnly: true
```

---

## Variables

### Galera cluster options

Set `worker.clusterOptions` to a Galera options string, for example:

```yaml
worker:
  clusterOptions: "gcache.size=16G;gcache.recover=yes"
```

The chart passes this string as `AS options` in `CREATE CLUSTER` and `JOIN CLUSTER` when a worker first creates or joins the cluster. The default is `""`, which leaves these queries unchanged. These are cluster options, **not** directives for `worker.config.content` (`searchd`). Choose values appropriate for your workload; the example is not a recommended cache size.

**An upgrade does not update the options of an existing cluster.** A worker that is already a member skips `CREATE CLUSTER` / `JOIN CLUSTER`, even if `worker.clusterOptions` changes in Helm values. Plan and verify changes to an existing cluster separately; a successful `helm upgrade` does not prove the new options took effect.

| Variable | Description                                                                                                               | Default                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                             |
|---|---------------------------------------------------------------------------------------------------------------------------|-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| balancer.enabled | Enable/disable the load balancer | true |
| balancer.replicaCount | Default balancers count (number of replicas)                                                                              | 1                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| balancer.podLabels | Additional labels added only to balancer pods. Merged with `podLabels`. | {} |
| balancer.runInterval | How often to check for schema changes on workers, seconds                                                                 | 5                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| balancer.config.agent.conn | Remote agent connection mode. Set to `pconn` to generate agents with `[conn=pconn]`. Requires `persistent_connections_limit > 0` in `balancer.config.content` to enable persistent connections. | "" |
| balancer.config.content | Balancer config (only section `searchd`)                                                                                  | searchd<br>      {<br>       listen = /var/run/mysqld/mysqld.sock:mysql<br>        listen = 9306:mysql<br>        listen = 9308:http<br>        log = /dev/stdout<br>        query_log = /dev/stdout<br>        query_log_format = sphinxql<br>        pid_file = /var/run/manticore/searchd.pid<br>        binlog_path = /var/lib/manticore/data<br>      }                                                                                                                                                                                                                        |
| worker.replicaCount | Default workers count (number of replicas)                                                                                | 3                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| worker.podLabels | Additional labels added only to worker pods. Merged with `podLabels`. Useful for external traffic selectors such as `appgroup: manticore-indexes`. | {} |
| worker.replicationMode | Workers replication mode                                                                                                  | master-slave                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| worker.clusterName | Name of replication cluster                                                                                               | manticore                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| worker.searchd.extraArgs | Extra command-line arguments appended to the worker `searchd` process. Only long-form flags are allowed: `--flag` or `--flag=value` | []                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| worker.clusterOptions | Galera options supplied when creating or joining a cluster; does not update existing cluster members. | "" |
| worker.persistence.size | Worker max storage size (mounted volume)                                                                                  | 1Gi                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                 |
| worker.persistence.storageClass | Worker storage class                                                                                                      | -                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| worker.persistence.volumeAttributesClassName | Optional Kubernetes VolumeAttributesClass assigned to worker PVCs. Requires a compatible CSI driver. | unset |
| worker.config.content | Worker config (only section `searchd`). <br>**Important**: you must always pass `$hostname` to the config for proper functioning | searchd<br>      {<br>        listen = /var/run/mysqld/mysqld.sock:mysql<br>        listen = 9306:mysql<br>        listen = 9308:http<br>        listen = 9301:mysql_vip<br>        listen = $hostname:9312<br>        listen = $hostname:9315-9415:replication<br>        node_address = $hostname<br>        binlog_path = /var/lib/manticore<br>        log = /dev/stdout<br>        query_log = /dev/stdout<br>        query_log_format = sphinxql<br>        pid_file = /var/run/manticore/searchd.pid<br>        data_dir = /var/lib/manticore<br>        shutdown_timeout = 25s<br>        auto_optimize = 0<br>      } |
| worker.wordforms.enabled | Mount wordforms into worker pods                                                                                         | false                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               |
| worker.wordforms.mountPath | Mount path for ConfigMap-backed wordforms                                                                               | /usr/share/manticore/wordforms                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| worker.wordforms.configMaps | User-created ConfigMaps to project under `worker.wordforms.mountPath`                                                  | []                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| worker.wordforms.extraVolumes | Extra worker volumes for large wordforms                                                                               | []                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| worker.wordforms.extraVolumeMounts | Extra worker volume mounts for large wordforms                                                                    | []                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| exporter.enabled | Enable Prometheus exporter                                                                                             | false                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               |

### Additional Variables
<details>
<summary>Click to expand</summary>

| Variable                             | Description                                                                                         | Default                                                                                            |
|--------------------------------------|-----------------------------------------------------------------------------------------------------|----------------------------------------------------------------------------------------------------|
| balancer.image.repository            | Balancer docker image repository                                                                    | Docker hub                                                                                         |
| balancer.image.tag                   | Balancer image version                                                                              | Same as chart version                                                                              |
| balancer.image.pullPolicy            | Balancer docker image update policy                                                                 | IfNotPresent                                                                                       |
| balancer.service.ql.port             | Balancer service SQL port (for searchd)                                                             | 9306                                                                                               |
| balancer.service.ql.targetPort       | Balancer service SQL targetPort (for searchd)                                                       | 9306                                                                                               |
| balancer.service.http.port           | Balancer service HTTP port (for searchd)                                                            | 9306                                                                                               |
| balancer.service.http.targetPort     | Balancer service HTTP targetPort (for searchd)                                                      | 9306                                                                                               |
| balancer.service.observer.port       | Balancer service port (for observer)                                                                | 8080                                                                                               |
| balancer.service.observer.targetPort | Balancer service targetPort (for observer)                                                          | 8080                                                                                               |
| balancer.service.binary.port         | Balancer service binary port (for searchd)                                                          | 9312                                                                                               |
| balancer.service.binary.targetPort   | Balancer service binary targetPort (for searchd)                                                    | 9312                                                                                               |
| balancer.config.path                 | Path to balancer config                                                                             | /mnt/configmap.conf                                                                                |
| balancer.config.table_ha_strategy    | Distributed indexes HA strategy                                                                     | nodeads                                                                                            |
| balancer.resources                   | Allows to set resources for balancer like mem or cpu requests and limits (see k8s docs for details) | {}                                                                                                 |
| worker.image.repository              | Worker docker image repository                                                                      | Docker hub                                                                                         |
| worker.image.tag                     | Worker image version                                                                                | Same as chart version                                                                              |
| worker.image.pullPolicy              | Worker docker image update policy                                                                   | IfNotPresent                                                                                       |
| worker.quorumRecovery                | Worker quorum auto recovery                                                                         | false                                                                                              |
| worker.quorumCheckInterval           | Check quorum ever so often (seconds)                                                                | 15                                                                                                 |
| worker.autoAddTablesInCluster        | Automatically adds all tables into cluster                                                          | 15                                                                                                 |
| worker.service.ql.port               | Worker service SQL port                                                                             | 9306                                                                                               |
| worker.service.ql.targetPort         | Worker service SQL targetPort                                                                       | 9306                                                                                               |
| worker.service.http.port             | Worker service HTTP port                                                                            | 9306                                                                                               |
| worker.service.http.targetPort       | Worker service HTTP targetPort                                                                      | 9306                                                                                               |
| worker.config.path                   | Path to worker config                                                                               | /mnt/configmap.conf                                                                                |
| worker.mlock.enabled                 | Adds `CAP_IPC_LOCK` to the worker container. Enable this when `worker.config.content` uses `access_* = mlock`, otherwise Kubernetes may allow only a very small locked-memory limit and Manticore can log `mlock() failed: Cannot allocate memory` even when the pod has enough RAM. | false                                                                                              |
| worker.mlock.validate                | Fails Helm rendering when `worker.config.content` uses `access_* = mlock` but neither `worker.mlock.enabled` nor `securityContext.capabilities.add: [IPC_LOCK]` is configured. | true                                                                                               |
| worker.resources                     | Allows to set resources for worker like mem or cpu requests and limits (see k8s docs for details)   | {}                                                                                                 |
| nameOverride                         | Allows to override chart name                                                                       | ""                                                                                                 |
| fullNameOverride                     | Allows to override full chart name                                                                  | ""                                                                                                 |
| serviceAccount.annotations           | Allows to add service account annotations                                                           | ""                                                                                                 |
| serviceAccount.name                  | Service account name                                                                                | "manticore-sa"                                                                                     |
| podAnnotations                       | Allows to set pods annotations for worker and balancer                                              | {}                                                                                                 |
| podLabels                            | Additional labels added to worker and balancer pods. Chart selector labels cannot be overridden. Use `worker.podLabels` or `balancer.podLabels` for component-specific labels. | {}                                                                                                 |
| podSecurityContext                   | Allows to set pod security contexts                                                                 | {}                                                                                                 |
| securityContext                      | Allows to set security contexts (see k8s docs for details). Add `capabilities.add: [IPC_LOCK]`, or set `worker.mlock.enabled=true`, when Manticore uses `access_* = mlock`. | {}                                                                                                 |
| nodeSelector                         | Allows to set node selector for worker and balancer                                                 | {}                                                                                                 |
| tolerations                          | Allows to set tolerations (see k8s docs for details)                                                | {}                                                                                                 |
| affinity                             | Allows to set affinity (see k8s docs for details)                                                   | {}                                                                                                 |
| exporter.annotations                 | Prometheus exporter annotations (Need for correct resolving)                                        | prometheus.io/path: /metrics<br>    prometheus.io/port: "9308"<br>    prometheus.io/scrape: "true" |
| exporter.resources                   | Allows to set resources for exporter like mem or cpu requests and limits (see k8s docs for details) | {}                                                                                                 |
| optimize.enabled                     | Switch on auto optimize script                                                                      | true                                                                                               |
| optimize.interval                    | Interval in seconds for running optimize script                                                     | 30                                                                                                 |
| serviceMonitor.enabled               | Enables service monitor resource for exporting runtime metrics to Prometheus                        | false                                                                                              |
| serviceMonitor.interval              | Set how frequently Prometheus should scrape                        | 30s                                                                                                |
| serviceMonitor.scrapeTimeout         | Set timeout for scrape                        | 10s                                                                                                |
| global.clusterDomainSuffix           | DNS suffix for cluster, to allow for configuration stripping of cluster suffix                      | cluster.local                                                                                      |

</details>

---

## Uninstallation
To uninstall the Helm chart:
```bash
helm uninstall manticore -n manticore
```
Delete PVCs manually or delete the entire namespace to remove persistent data.
