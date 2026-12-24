<?php

return [
    'user.provisioner.quota' => '<b>:actor</b> changed the quota from :old_cpu CPU, :old_memory memory, :old_disk disk, :old_servers servers to :new_cpu CPU, :new_memory memory, :new_disk disk, :new_servers servers.',
    'user.provisioner.quota_removed' => '<b>:actor</b> removed the quota override. It was :old_cpu CPU, :old_memory memory, :old_disk disk, :old_servers servers. The account now uses :new_cpu CPU, :new_memory memory, :new_disk disk, :new_servers servers.',
    'user.provisioner.quota_access' => '<b>:actor</b> changed which eggs and nodes the quota allows. Eggs: :eggs. Nodes: :nodes.',
    'user.provisioner.quota_ban' => '<b>:actor</b> blocked this account from creating, resizing, and deleting servers.',
    'user.provisioner.quota_unban' => '<b>:actor</b> allowed this account to use its quota again.',
    'server.provisioner.create' => 'Created the server with <b>:cpu%</b> CPU, <b>:memory:suffix</b> memory, and <b>:disk:suffix</b> disk',
    'server.provisioner.resources' => 'Changed the resources from <b>:old_cpu%</b> CPU, <b>:old_memory:suffix</b> memory, and <b>:old_disk:suffix</b> disk to <b>:new_cpu%</b> CPU, <b>:new_memory:suffix</b> memory, and <b>:new_disk:suffix</b> disk',
    'server.provisioner.delete' => 'Deleted the server <b>:name</b>',
];
