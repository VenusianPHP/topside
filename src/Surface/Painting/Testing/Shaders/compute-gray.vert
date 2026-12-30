#version 450

layout(std140, set = 0, binding = 0) uniform Block {
    vec4 bounds;   /* left, right, bottom and top, in clip space */
} block;

void main()
{
    vec2 corner = vec2(float(gl_VertexIndex & 1), float(gl_VertexIndex >> 1));
    gl_Position = vec4(mix(block.bounds.xz, block.bounds.yw, corner), 0.0, 1.0);
}
