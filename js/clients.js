// CLIENT MANAGEMENT TAB FUNCTIONALITY
// Mirrors users.js but for mp3_clients

let pendingAddClient = null;
let allAuthorizedClients = []; // Store for filtering

async function loadAuthorizedClients() {
    try {
        const response = await fetch('api_clients.php?action=list');
        const data = await response.json();

        if (data.success) {
            allAuthorizedClients = data.users; // Store global
            renderAuthorizedClients(allAuthorizedClients);
            document.getElementById('authorizedClientCount').textContent =
                `(${allAuthorizedClients.length} device${allAuthorizedClients.length !== 1 ? 's' : ''})`;

            // Re-apply filter if exists
            const searchVal = document.getElementById('clientSearchInput')?.value;
            if (searchVal) filterAuthorizedClients(searchVal);
        } else {
            showClientsError('Failed to load clients: ' + data.error);
        }
    } catch (error) {
        showClientsError('Network error: ' + error.message);
    }
}

function filterAuthorizedClients(query) {
    if (!query) {
        renderAuthorizedClients(allAuthorizedClients);
        return;
    }

    const lowerQuery = query.toLowerCase();
    const filtered = allAuthorizedClients.filter(client => {
        const name = (client.fullname || '').toLowerCase();
        const id = (client.BiometricsID || '').toLowerCase();
        return name.includes(lowerQuery) || id.includes(lowerQuery);
    });

    renderAuthorizedClients(filtered);
}

function renderAuthorizedClients(users) {
    const container = document.getElementById('authorizedClientsList');

    if (users.length === 0) {
        // Different message if it's a search result vs empty db
        const isSearch = document.getElementById('clientSearchInput')?.value.length > 0;

        container.innerHTML = `
            <div class="px-6 py-12 text-center text-gray-500">
                <i class="fa-solid ${isSearch ? 'fa-search' : 'fa-laptop-medical'} text-4xl mb-3"></i>
                <p>${isSearch ? 'No matching clients found' : 'No authorized clients yet'}</p>
                ${!isSearch ? '<p class="text-sm mt-1">Click "Add Client" to grant access</p>' : ''}
            </div>
        `;
        return;
    }

    container.innerHTML = users.map(user => {
        const fullName = user.fullname || 'Unknown User';
        const safeName = escapeHtml(fullName);

        return `
            <div class="grid grid-cols-[1fr_2fr_100px] gap-4 px-6 py-4 hover:bg-[#1a1a1a] transition items-center">
                <span class="text-pink-custom font-mono">${escapeHtml(user.BiometricsID)}</span>
                <span class="text-white">${safeName}</span>
                <div class="text-right">
                    <button onclick="removeAuthorizedClient('${escapeHtml(user.BiometricsID)}', '${safeName}')" 
                        class="text-red-400 hover:text-red-300 transition p-2" title="Remove Access">
                        <i class="fa-solid fa-trash-can"></i>
                    </button>
                </div>
            </div>
        `;
    }).join('');
}

// Add Client Modal Functions
function openAddClientModal() {
    document.getElementById('addClientBiometricsInput').value = '';
    document.getElementById('addClientNameDisplay').value = '';
    document.getElementById('addClientStatus').classList.add('hidden');
    document.getElementById('confirmAddClientBtn').disabled = true;
    pendingAddClient = null;

    document.getElementById('addClientModal').classList.remove('hidden');
    document.getElementById('addClientModal').classList.add('flex');

    // Focus on input
    setTimeout(() => document.getElementById('addClientBiometricsInput').focus(), 100);
}

function closeAddClientModal() {
    document.getElementById('addClientModal').classList.add('hidden');
    document.getElementById('addClientModal').classList.remove('flex');
    pendingAddClient = null;
}

async function lookupClient() {
    const biometricsId = document.getElementById('addClientBiometricsInput').value.trim();
    const statusDiv = document.getElementById('addClientStatus');
    const nameInput = document.getElementById('addClientNameDisplay');
    const addBtn = document.getElementById('confirmAddClientBtn');

    if (!biometricsId) {
        statusDiv.innerHTML = '<span class="text-yellow-400"><i class="fa-solid fa-exclamation-circle mr-1"></i>Please enter a BiometricsID</span>';
        statusDiv.classList.remove('hidden');
        return;
    }

    // Show loading
    statusDiv.innerHTML = '<span class="text-gray-400"><i class="fa-solid fa-spinner fa-spin mr-1"></i>Looking up user...</span>';
    statusDiv.classList.remove('hidden');
    nameInput.value = '';
    addBtn.disabled = true;
    pendingAddClient = null;

    try {
        const response = await fetch(`api_clients.php?action=search&q=${encodeURIComponent(biometricsId)}`);
        const data = await response.json();

        if (data.success) {
            const exactMatch = data.users.find(u => u.BiometricsID === biometricsId);

            if (exactMatch) {
                // Check explicitly for 1 or "1" because PHP/PDO might return string "0" which is truthy in JS
                if (exactMatch.is_authorized == 1) {
                    statusDiv.innerHTML = '<span class="text-yellow-400"><i class="fa-solid fa-exclamation-triangle mr-1"></i>This client is already authorized</span>';
                    nameInput.value = exactMatch.fullname || 'Unknown';
                    addBtn.disabled = true;
                } else {
                    statusDiv.innerHTML = '<span class="text-green-400"><i class="fa-solid fa-check-circle mr-1"></i>Available! Ready to add.</span>';
                    nameInput.value = exactMatch.fullname || 'Unknown';
                    nameInput.classList.remove('text-gray-400');
                    nameInput.classList.add('text-white');
                    addBtn.disabled = false;
                    pendingAddClient = {
                        biometricsId: exactMatch.BiometricsID,
                        fullname: exactMatch.fullname
                    };
                }
            } else {
                statusDiv.innerHTML = `<span class="text-red-400"><i class="fa-solid fa-times-circle mr-1"></i>User not found in Employee Master List</span>`;
                nameInput.value = '';
                addBtn.disabled = true;
            }
        } else {
            statusDiv.innerHTML = `<span class="text-red-400"><i class="fa-solid fa-times-circle mr-1"></i>${escapeHtml(data.error)}</span>`;
            nameInput.value = '';
            addBtn.disabled = true;
        }

    } catch (error) {
        statusDiv.innerHTML = '<span class="text-red-400"><i class="fa-solid fa-times-circle mr-1"></i>Network error</span>';
        addBtn.disabled = true;
    }
}

async function confirmAddClient() {
    if (!pendingAddClient) return;

    const statusDiv = document.getElementById('addClientStatus');
    const addBtn = document.getElementById('confirmAddClientBtn');

    addBtn.disabled = true;
    statusDiv.innerHTML = '<span class="text-gray-400"><i class="fa-solid fa-spinner fa-spin mr-1"></i>Adding client...</span>';

    try {
        const formData = new FormData();
        formData.append('action', 'add');
        formData.append('biometrics_id', pendingAddClient.biometricsId);

        const response = await fetch('api_clients.php', {
            method: 'POST',
            body: formData
        });

        const data = await response.json();

        if (data.success) {
            showToast(`${pendingAddClient.fullname} has been granted client access`, 'success');
            closeAddClientModal();
            loadAuthorizedClients();
        } else {
            statusDiv.innerHTML = `<span class="text-red-400"><i class="fa-solid fa-times-circle mr-1"></i>${escapeHtml(data.error)}</span>`;
            addBtn.disabled = false;
        }
    } catch (error) {
        statusDiv.innerHTML = '<span class="text-red-400"><i class="fa-solid fa-times-circle mr-1"></i>Network error</span>';
        addBtn.disabled = false;
    }
}

// REMOVE CLIENT - MODAL LOGIC
let pendingRemoveClientId = null;
let pendingRemoveClientName = '';

function removeAuthorizedClient(biometricsId, name) {
    pendingRemoveClientId = biometricsId;
    pendingRemoveClientName = name;

    document.getElementById('removeClientName').textContent = name;
    document.getElementById('removeClientModal').classList.remove('hidden');
    document.getElementById('removeClientModal').classList.add('flex');
}

function closeRemoveClientModal() {
    document.getElementById('removeClientModal').classList.add('hidden');
    document.getElementById('removeClientModal').classList.remove('flex');
    pendingRemoveClientId = null;
    pendingRemoveClientName = '';
}

async function confirmRemoveClient() {
    if (!pendingRemoveClientId) return;

    // UI Feedback is immediate closing for now, or could show spinner
    const idToDelete = pendingRemoveClientId;
    const nameToDelete = pendingRemoveClientName;
    closeRemoveClientModal();

    try {
        const formData = new FormData();
        formData.append('action', 'remove');
        formData.append('biometrics_id', idToDelete);

        const response = await fetch('api_clients.php', {
            method: 'POST',
            body: formData
        });

        const data = await response.json();

        if (data.success) {
            showToast(`Client access for ${nameToDelete} removed`, 'success');
            loadAuthorizedClients();
        } else {
            showToast(data.error, 'error');
        }
    } catch (error) {
        showToast('Network error: ' + error.message, 'error');
    }
}

function showClientsError(message) {
    document.getElementById('authorizedClientsList').innerHTML = `
        <div class="px-6 py-8 text-center text-red-400">
            <i class="fa-solid fa-exclamation-triangle text-2xl mb-2"></i>
            <p>${escapeHtml(message)}</p>
        </div>
    `;
}

// Allow Enter key to trigger lookup
document.addEventListener('DOMContentLoaded', function () {
    const input = document.getElementById('addClientBiometricsInput');
    if (input) {
        input.addEventListener('keypress', function (e) {
            if (e.key === 'Enter') {
                lookupClient();
            }
        });
    }
});
